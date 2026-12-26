// Issues the mdoc credentials of credentials.json with SUNET/vc, and verifies one made elsewhere. See README.md.
package main

import (
	"context"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/base64"
	"encoding/json"
	"fmt"
	"io"
	"math/big"
	"os"
	"strings"
	"time"

	"github.com/SUNET/vc/pkg/mdoc"
	"github.com/SUNET/vc/pkg/trust"
)

const docType = "eu.europa.ec.eudi.pid.1"

type credential struct {
	Name       string `json:"name"`
	DocType    string `json:"docType"`
	DeviceKeyX string `json:"deviceKeyX"`
	DeviceKeyY string `json:"deviceKeyY"`
	VerifyAt   string `json:"verifyAt"`
	Credential string `json:"credential"`
}

// trustAll takes any signer: what is checked here is the credential, not who issued it.
type trustAll struct{}

func (trustAll) Evaluate(context.Context, *trust.EvaluationRequest) (*trust.TrustDecision, error) {
	return &trust.TrustDecision{Trusted: true}, nil
}

func (trustAll) SupportsKeyType(trust.KeyType) bool { return true }

func check(err error) {
	if err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}

func key(curve elliptic.Curve) *ecdsa.PrivateKey {
	k, err := ecdsa.GenerateKey(curve, rand.Reader)
	check(err)
	return k
}

func certificate(name string, isCa bool, k *ecdsa.PrivateKey, parent *x509.Certificate, parentKey *ecdsa.PrivateKey, now time.Time) *x509.Certificate {
	serial, err := rand.Int(rand.Reader, big.NewInt(1<<62))
	check(err)
	usage := x509.KeyUsageDigitalSignature
	if isCa {
		usage = x509.KeyUsageCertSign | x509.KeyUsageCRLSign
	}
	template := &x509.Certificate{
		SerialNumber:          serial,
		Subject:               pkix.Name{Country: []string{"UT"}, CommonName: name},
		NotBefore:             now.Add(-time.Hour),
		NotAfter:              now.AddDate(0, 3, 0),
		KeyUsage:              usage,
		BasicConstraintsValid: true,
		IsCA:                  isCa,
	}
	if parent == nil {
		parent, parentKey = template, k
	}
	der, err := x509.CreateCertificate(rand.Reader, template, parent, &k.PublicKey, parentKey)
	check(err)
	c, err := x509.ParseCertificate(der)
	check(err)
	return c
}

func issue(name string, curve elliptic.Curve, digest mdoc.DigestAlgorithm, hasIntermediate bool) credential {
	now := time.Now().UTC().Truncate(time.Second)
	rootKey, signerKey, deviceKey := key(curve), key(curve), key(curve)
	issuer, issuerKey := certificate("Test IACA", true, rootKey, nil, nil, now), rootKey
	chain := []*x509.Certificate{}
	if hasIntermediate {
		k := key(curve)
		issuer, issuerKey = certificate("Test Intermediate", true, k, issuer, rootKey, now), k
		chain = append(chain, issuer)
	}
	chain = append([]*x509.Certificate{certificate("Test Signer", false, signerKey, issuer, issuerKey, now)}, chain...)

	i, err := mdoc.NewIssuer(mdoc.IssuerConfig{SignerKey: signerKey, CertificateChain: chain, DigestAlgorithm: digest})
	check(err)
	// SUNET/vc reads the clock again for "signed", which must not be later than "validFrom".
	validFrom, validUntil := now.Add(time.Minute), now.AddDate(0, 1, 0)
	issued, err := i.Issue(&mdoc.IssuanceRequest{
		DevicePublicKey: &deviceKey.PublicKey,
		ValidFrom:       &validFrom,
		ValidUntil:      &validUntil,
		Schema: &mdoc.MDDLSchema{DocType: docType, Claims: map[string]mdoc.NamespaceClaims{
			docType: {
				"family_name":    {},
				"birth_date":     {ValueType: "full-date"},
				"place_of_birth": {},
				"nationality":    {},
				"issuance_time":  {ValueType: "tdate"},
				"age_over_18":    {},
				"age_in_years":   {ValueType: "int"},
				"portrait":       {ValueType: "bstr"},
			},
			"org.example.other": {"family_name": {}},
		}},
		DocumentData: []byte(`{"family_name":"Đurić","birth_date":"1985-03-15","place_of_birth":{"locality":"Zagreb",` +
			`"country":"HR"},"nationality":["HR","UT"],"issuance_time":"2026-12-26T00:00:00Z","age_over_18":true,` +
			`"age_in_years":41,"portrait":"/9j/4A=="}`),
	})
	check(err)
	encoder, err := mdoc.NewCBOREncoder()
	check(err)
	bytes, err := encoder.Marshal(issued.DocumentMdoc.Documents[0].IssuerSigned)
	check(err)
	size := (curve.Params().BitSize + 7) / 8
	return credential{
		Name:       name,
		DocType:    docType,
		DeviceKeyX: base64.RawURLEncoding.EncodeToString(deviceKey.X.FillBytes(make([]byte, size))),
		DeviceKeyY: base64.RawURLEncoding.EncodeToString(deviceKey.Y.FillBytes(make([]byte, size))),
		VerifyAt:   validFrom.AddDate(0, 0, 1).Format(time.RFC3339),
		Credential: base64.RawURLEncoding.EncodeToString(bytes),
	}
}

func verify(credential string) {
	bytes, err := base64.RawURLEncoding.DecodeString(strings.TrimSpace(credential))
	check(err)
	encoder, err := mdoc.NewCBOREncoder()
	check(err)
	var issuerSigned mdoc.IssuerSignedMdoc
	check(encoder.Unmarshal(bytes, &issuerSigned))
	verifier, err := mdoc.NewVerifier(mdoc.VerifierConfig{TrustEvaluator: trustAll{}})
	check(err)
	mso, elements, err := verifier.VerifyIssuerSigned(&issuerSigned, docType)
	check(err)
	fmt.Printf("verified: %s, %s\n", mso.DocType, mso.DigestAlgorithm)
	for nameSpace, values := range elements {
		for identifier, value := range values {
			fmt.Printf("%s %s = %v\n", nameSpace, identifier, value)
		}
	}
}

func main() {
	if len(os.Args) > 1 && os.Args[1] == "verify" {
		input, err := io.ReadAll(os.Stdin)
		check(err)
		verify(string(input))
		return
	}
	output, err := json.MarshalIndent([]credential{
		issue("P-256, SHA-256, one certificate", elliptic.P256(), mdoc.DigestAlgorithmSHA256, false),
		issue("P-384, SHA-512, two certificates", elliptic.P384(), mdoc.DigestAlgorithmSHA512, true),
	}, "", "  ")
	check(err)
	fmt.Println(string(output))
}
