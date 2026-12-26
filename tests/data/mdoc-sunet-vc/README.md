# mdoc credentials of SUNET/vc

`credentials.json` has mdoc credentials (`IssuerSigned`, in base64url) which
another implementation issued, [SUNET/vc](https://github.com/SUNET/vc) at commit
`420a787343acecb88aad112ba7c74e264678383d`. `SunetVcInteropTest` reads and
verifies them at the moment in `verifyAt`, since the credentials and their
certificates expire.

`main.go` made them. To make them again, put it into a checkout of SUNET/vc and run
it there:

```shell
mkdir -p cmd/interop && cp <this directory>/main.go cmd/interop/
go run ./cmd/interop > <this directory>/credentials.json
```

The private keys are thrown away, and the names in the certificates are made up.

With `verify` for an argument, the program verifies a credential from its standard
input instead, for checking what this library issues:

```shell
go run ./cmd/interop verify < credential.txt
```

It then trusts any certificate. SUNET/vc takes SHA-256 and SHA-512 digests, and
refuses SHA-384.
