---
author:
- Kristina Yasuda
- Torsten Lodderstedt
- Christian Bormann
- Joseph Heenan
description:  This specification defines a profile of OpenID for Verifiable Credentials in combination with the credential formats IETF SD-JWT VC and ISO mdoc . The aim is to select features and to define a set of requirements for the existing specifications to enable interoperability among Issuers, Wallets, and Verifiers of Credentials where a high level of security and privacy is required. The profiled specifications include OpenID for Verifiable Credential Issuance , OpenID for Verifiable Presentations , IETF SD-JWT VC , and ISO mdoc .
generator: xml2rfc 3.16.0
ietf.draft: openid4vc-high-assurance-interoperability-profile-1_0-07
keyword:
- security
- openid4vc
- sd-jwt
- sd-jwt-vc
- mdoc
lang: en
scripts: Common,Latin
title: OpenID4VC High Assurance Interoperability Profile 1.0
viewport: initial-scale=1.0
---

                   openid4vc-high-assurance-interoperabilit   December 2025
  ---------------- ------------------------------------------ ---------------
  Yasuda, et al.   Standards Track                            \[Page\]

Workgroup:
:   Digital Credentials Protocols

Published:
:   24 December 2025

Status:
:   Final

Authors:

:   K. Yasuda

    SPRIND

    T. Lodderstedt

    SPRIND

    C. Bormann

    SPRIND

    J. Heenan

    Authlete

# OpenID4VC High Assurance Interoperability Profile 1.0

## [Abstract](#abstract)

This specification defines a profile of OpenID for Verifiable Credentials in combination with the credential formats IETF SD-JWT VC \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\] and ISO mdoc \[[ISO.18013-5](#ISO.18013-5)\]. The aim is to select features and to define a set of requirements for the existing specifications to enable interoperability among Issuers, Wallets, and Verifiers of Credentials where a high level of security and privacy is required. The profiled specifications include OpenID for Verifiable Credential Issuance \[[OIDF.OID4VCI](#OIDF.OID4VCI)\], OpenID for Verifiable Presentations \[[OIDF.OID4VP](#OIDF.OID4VP)\], IETF SD-JWT VC \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\], and ISO mdoc \[[ISO.18013-5](#ISO.18013-5)\].[¶](#section-abstract-1)

[▲](#)

## [Table of Contents](#name-table-of-contents)

-   [1](#section-1).  [Introduction](#name-introduction)

    -   [1.1](#section-1.1).  [Target Audience/Usage](#name-target-audience-usage)

    -   [1.2](#section-1.2).  [Errata Revisions](#name-errata-revisions)

    -   [1.3](#section-1.3).  [Requirements Notation and Conventions](#name-requirements-notation-and-c)

-   [2](#section-2).  [Terminology](#name-terminology)

-   [3](#section-3).  [Scope](#name-scope)

    -   [3.1](#section-3.1).  [Assumptions](#name-assumptions)

    -   [3.2](#section-3.2).  [Additional scenarios](#name-additional-scenarios)

    -   [3.3](#section-3.3).  [Standards Requirements](#name-standards-requirements)

    -   [3.4](#section-3.4).  [Out of Scope](#name-out-of-scope)

-   [4](#section-4).  [OpenID for Verifiable Credential Issuance](#name-openid-for-verifiable-crede)

    -   [4.1](#section-4.1).  [Issuer Metadata](#name-issuer-metadata)

    -   [4.2](#section-4.2).  [Credential Offer](#name-credential-offer)

    -   [4.3](#section-4.3).  [Authorization Endpoint](#name-authorization-endpoint)

    -   [4.4](#section-4.4).  [Token Endpoint](#name-token-endpoint)

        -   [4.4.1](#section-4.4.1).  [Wallet Attestation](#name-wallet-attestation)

    -   [4.5](#section-4.5).  [Credential Endpoint](#name-credential-endpoint)

        -   [4.5.1](#section-4.5.1).  [Key Attestation](#name-key-attestation)

-   [5](#section-5).  [OpenID for Verifiable Presentations](#name-openid-for-verifiable-prese)

    -   [5.1](#section-5.1).  [OpenID for Verifiable Presentations via Redirects](#name-openid-for-verifiable-presen)

    -   [5.2](#section-5.2).  [OpenID for Verifiable Presentations via W3C Digital Credentials API](#name-openid-for-verifiable-present)

    -   [5.3](#section-5.3).  [Requirements specific to Credential Formats](#name-requirements-specific-to-cr)

        -   [5.3.1](#section-5.3.1).  [ISO Mobile Documents or mdocs (ISO/IEC 18013 and ISO/IEC 23220 series)](#name-iso-mobile-documents-or-mdo)

        -   [5.3.2](#section-5.3.2).  [IETF SD-JWT VC](#name-ietf-sd-jwt-vc)

-   [6](#section-6).  [OpenID4VC Credential Format Profiles](#name-openid4vc-credential-format)

    -   [6.1](#section-6.1).  [IETF SD-JWT VC Profile](#name-ietf-sd-jwt-vc-profile)

        -   [6.1.1](#section-6.1.1).  [Issuer identification and key resolution to validate an issued Credential](#name-issuer-identification-and-k)

-   [7](#section-7).  [Requirements for Digital Signatures](#name-requirements-for-digital-si)

-   [8](#section-8).  [Hash Algorithms](#name-hash-algorithms)

-   [9](#section-9).  [Implementation Considerations](#name-implementation-consideratio)

    -   [9.1](#section-9.1).  [Requirements for browser/OS support of specific features](#name-requirements-for-browser-os)

    -   [9.2](#section-9.2).  [Interoperable Key Attestations](#name-interoperable-key-attestati)

    -   [9.3](#section-9.3).  [Ecosystem Implementation Considerations](#name-ecosystem-implementation-co)

        -   [9.3.1](#section-9.3.1).  [Non-normative Examples of Ecosystem-specific Extensions of this Specification](#name-non-normative-examples-of-e)

    -   [9.4](#section-9.4).  [Pre-Final Specifications](#name-pre-final-specifications)

-   [10](#section-10). [Security Considerations](#name-security-considerations)

    -   [10.1](#section-10.1).  [Incomplete or Incorrect Implementations of the Specifications and Conformance Testing](#name-incomplete-or-incorrect-imp)

    -   [10.2](#section-10.2).  [Key sizes](#name-key-sizes)

-   [11](#section-11). [Privacy Considerations](#name-privacy-considerations)

    -   [11.1](#section-11.1).  [Interoperable Key Attestations](#name-interoperable-key-attestatio)

-   [12](#section-12). [Normative References](#name-normative-references)

-   [13](#section-13). [Informative References](#name-informative-references)

-   [Appendix A](#appendix-A).  [IANA Considerations](#name-iana-considerations)

    -   [A.1](#appendix-A.1).  [Uniform Resource Identifier (URI) Schemes Registry](#name-uniform-resource-identifier)

        -   [A.1.1](#appendix-A.1.1).  [haip-vci](#name-haip-vci)

        -   [A.1.2](#appendix-A.1.2).  [haip-vp](#name-haip-vp)

-   [Appendix B](#appendix-B).  [Acknowledgements](#name-acknowledgements)

-   [Appendix C](#appendix-C).  [Notices](#name-notices)

-   [](#appendix-D)[Authors\' Addresses](#name-authors-addresses)

## [1.](#section-1) [Introduction](#name-introduction)

This specification defines a set of requirements for the existing specifications to enable interoperability among Issuers, Wallets, and Verifiers of Credentials where a high level of security and privacy is required. This specification is an interoperability profile that can be used by implementations in various contexts, be it a certain industry or a certain regulatory environment. Note that while this specification is aimed at high assurance use-cases, it can also be used for lower assurance use-cases.[¶](#section-1-1)

This specification aims to achieve a level of security and privacy that includes the following properties:[¶](#section-1-2)

-   Authenticity of claims: There is strong assurance that the claims within a Credential or Presentation are valid and bound to the correct Holder. This involves the policies and procedures used to collect and maintain the claims, the authentication of the Holder during issuance, and the protection of claim authenticity both at rest (in the wallet) and during presentation. The scope for this specification is: security of the issuance process, protection of issued credentials, and mechanisms for the Verifiers to access trustworthy information about the Issuer.[¶](#section-1-3.1)
-   Holder authentication: There is strong assurance that the Credential is presented by its legitimate Holder in a given transaction. This involves proof of Holder binding, which can be validated through several methods. The scope for this specification includes secure presentation of key-bound credentials and supporting Claim-based Binding when built on top of this functionality.[¶](#section-1-3.2)

Note: This specification defines the technical means by which holder authentication can be proven and claim authenticity can be protected using certain protocol and credential format features. Out of scope are concrete holder authentication mechanisms (which ensure only the holder can sign the presentation) and policies and procedures (as this is a technical interoperability profile and not a policy definition).[¶](#section-1-4)

Note: This specification fulfils some, but not all, of the requirements to meet the \"High\" Level of Assurance (LoA) as defined in the eIDAS Regulation \[[eIDAS2.0](#eIDAS2.0)\]. While this specification defines features intended for scenarios targeting a high level of security, these features must be combined with additional measures outside of the scope of HAIP to achieve LoA High compliance.[¶](#section-1-5)

This specification contains profiles of other specifications. It refers to the specifications required for implementations to interoperate among each other and for the optionalities mentioned in the referenced specifications, defines the set of features to be mandatory to implement.[¶](#section-1-6)

The specification uses OpenID for Verifiable Credential Issuance \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] and OpenID for Verifiable Presentations \[[OIDF.OID4VP](#OIDF.OID4VP)\] as the base protocols for issuance and presentation of Credentials, respectively. The credential formats used are IETF SD-JWT VC as specified in \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\] and ISO mdoc \[[ISO.18013-5](#ISO.18013-5)\]. Credentials in both IETF SD-JWT VC \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\] and ISO mdoc \[[ISO.18013-5](#ISO.18013-5)\] formats can be issued following a single interaction with the Authorization Server.[¶](#section-1-7)

A full list of the open standards used in this specification can be found in [Section 3.3](#standards-requirements).[¶](#section-1-8)

### [1.1.](#section-1.1) [Target Audience/Usage](#name-target-audience-usage)

The target audience of this specification is implementers who require a high level of security and privacy for their solutions. A non-exhaustive list of the interested parties includes anyone implementing [eIDAS 2.0](https://eur-lex.europa.eu/legal-content/EN/TXT/HTML/?uri=OJ:L_202401183), [California Department of Motor Vehicles](https://www.dmv.ca.gov/portal/), [Open Wallet Foundation (OWF)](https://openwallet.foundation/), [IDunion](https://idunion.org/?lang=en), [GAIN](https://gainforum.org/), and [the Trusted Web project of the Japanese government](https://trustedweb.go.jp/en), but is expected to grow to include other jurisdictions and private sector companies.[¶](#section-1.1-1)

### [1.2.](#section-1.2) [Errata Revisions](#name-errata-revisions)

The latest revision of this specification, incorporating any errata updates, is published at [openid4vc-high-assurance-interoperability-profile-1_0](https://openid.net/specs/openid4vc-high-assurance-interoperability-profile-1_0.html). The text of the final specification as approved will always be available at [openid4vc-high-assurance-interoperability-profile-1_0-final](https://openid.net/specs/openid4vc-high-assurance-interoperability-profile-1_0-final.html). When referring to this specification from other documents, it is recommended to reference [openid4vc-high-assurance-interoperability-profile-1_0](https://openid.net/specs/openid4vc-high-assurance-interoperability-profile-1_0.html).[¶](#section-1.2-1)

### [1.3.](#section-1.3) [Requirements Notation and Conventions](#name-requirements-notation-and-c)

The key words \"MUST\", \"MUST NOT\", \"REQUIRED\", \"SHALL\", \"SHALL NOT\", \"SHOULD\", \"SHOULD NOT\", \"RECOMMENDED\", \"NOT RECOMMENDED\", \"MAY\", and \"OPTIONAL\" in this document are to be interpreted as described in BCP 14 \[[RFC2119](#RFC2119)\] \[[RFC8174](#RFC8174)\] when, and only when, they appear in all capitals, as shown here.[¶](#section-1.3-1)

## [2.](#section-2) [Terminology](#name-terminology)

This specification uses the terms \"Holder\", \"Issuer\", \"Verifier\", \"Wallet\", \"Wallet Attestation\", \"Credential Type\" and \"Verifiable Credential\" as defined in \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] and \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-2-1)

This specification also defines the following term. In the case where a term has a definition that differs, the definition below is authoritative.[¶](#section-2-2)

Ecosystem:
:   A group of Issuers, Wallets and Verifiers that have a common set of rules by which they operate. The rules may be determined, for example, by a regulation, law or domain/sector.[¶](#section-2-3.2)
:   

## [3.](#section-3) [Scope](#name-scope)

This specification enables interoperable implementations of the following flows:[¶](#section-3-1)

-   Issuance of Credentials using OpenID for Verifiable Credential Issuance[¶](#section-3-2.1)
-   Presentation of Credentials using OpenID for Verifiable Presentations with redirects[¶](#section-3-2.2)
-   Presentation of Credentials using OpenID for Verifiable Presentations with the W3C Digital Credentials API[¶](#section-3-2.3)

Implementations of this specification do not have to implement all the flows listed above, but they MUST be compliant to all the requirements for a flow they choose to implement, as well as the requirements in the non-flow specific sections.[¶](#section-3-3)

For each flow, at least one of the Credential profiles defined in [Section 6](#vc-profiles) MUST be supported:[¶](#section-3-4)

-   IETF SD-JWT VC[¶](#section-3-5.1)
-   ISO mdocs[¶](#section-3-5.2)

A parameter listed as optional to be implemented in a specification that is being profiled (e.g., OpenID4VCI, OpenID4VP, W3C Digital Credentials API, IETF SD-JWT VC, and ISO mdoc) remains optional unless stated otherwise in this specification.[¶](#section-3-6)

The Profile of OpenID4VCI defines Wallet Attestation and Key Attestation.[¶](#section-3-7)

The Profile of IETF SD-JWT VC defines the following aspects:[¶](#section-3-8)

-   Status management of the Credentials, including revocation[¶](#section-3-9.1)
-   Cryptographic Key Binding[¶](#section-3-9.2)
-   Issuer key resolution[¶](#section-3-9.3)
-   Issuer identification (as prerequisite for trust management)[¶](#section-3-9.4)

Note that when OpenID4VP is used, the Wallet and the Verifier can either be remote or in-person.[¶](#section-3-10)

### [3.1.](#section-3.1) [Assumptions](#name-assumptions)

Assumptions made are the following:[¶](#section-3.1-1)

-   The Issuer uses the Wallet features defined in this specification (via Wallet invocation mechanism)[¶](#section-3.1-2.1)
-   There are mechanisms in place for Verifiers to discover Wallets\' and Issuers\' capabilities[¶](#section-3.1-2.2)
-   There are mechanisms in place for Wallets to discover Verifiers\' capabilities[¶](#section-3.1-2.3)
-   There are mechanisms in place for Issuers to discover Wallets\' capabilities[¶](#section-3.1-2.4)

### [3.2.](#section-3.2) [Additional scenarios](#name-additional-scenarios)

Below is a non-exhaustive list of scenarios that can be realized with this specification:[¶](#section-3.2-1)

-   Combined Issuance of IETF SD-JWT VC and ISO mdoc[¶](#section-3.2-2.1)
-   Both issuer-initiated and wallet-initiated issuance[¶](#section-3.2-2.2)
-   Issuance and presentation of Credentials with and without cryptographic holder binding[¶](#section-3.2-2.3)

### [3.3.](#section-3.3) [Standards Requirements](#name-standards-requirements)

The standards that are being profiled in this specification are:[¶](#section-3.3-1)

-   OpenID for Verifiable Credential Issuance \[[OIDF.OID4VCI](#OIDF.OID4VCI)\][¶](#section-3.3-2.1)
-   OpenID for Verifiable Presentations \[[OIDF.OID4VP](#OIDF.OID4VP)\][¶](#section-3.3-2.2)
-   W3C Digital Credentials API \[[w3c.digital_credentials_api](#w3c.digital_credentials_api)\][¶](#section-3.3-2.3)
-   SD-JWT-based Verifiable Credentials (SD-JWT VC) \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\][¶](#section-3.3-2.4)
-   ISO/IEC 18013-5:2021 Personal identification - ISO-compliant driving licence Part 5: Mobile driving licence (mDL) application \[[ISO.18013-5](#ISO.18013-5)\][¶](#section-3.3-2.5)

Note that these standards in turn build upon other underlying standards, and requirements in those underlying standards also need to be followed.[¶](#section-3.3-3)

### [3.4.](#section-3.4) [Out of Scope](#name-out-of-scope)

The following items are out of scope for the current version of this specification, but might be added in future versions:[¶](#section-3.4-1)

-   Trust Management refers to authorization of an Issuer to issue certain types of credentials, authorization of the Wallet to be issued certain types of credentials, authorization of the Verifier to receive certain types of credentials. Although X.509 PKI is extensively utilized in this specification, the methods for establishing trust or obtaining root certificates are out of the scope of this specification.[¶](#section-3.4-2.1)
-   Protocol for presentation of Verifiable Credentials for offline use-cases, e.g. over BLE.[¶](#section-3.4-2.2)

## [4.](#section-4) [OpenID for Verifiable Credential Issuance](#name-openid-for-verifiable-crede)

When implementing OpenID for Verifiable Credential Issuance, both the Wallet and the Credential Issuer:[¶](#section-4-1)

-   MUST support the authorization code flow.[¶](#section-4-2.1)
-   MUST support at least one of the following Credential Format Profiles defined in [Section 6](#vc-profiles): IETF SD-JWT VC or ISO mdoc. Ecosystems SHOULD clearly indicate which of these formats, IETF SD-JWT VC, ISO mdoc, or both, are required to be supported.[¶](#section-4-2.2)
-   MUST comply with the provisions of \[[FAPI2_Security_Profile](#FAPI2_Security_Profile)\] that are applicable to this specification. This includes, but is not limited to using PKCE \[[RFC7636](#RFC7636)\] with `S256` as the code challenge method, Pushed Authorization Requests (PAR) \[[RFC9126](#RFC9126)\] (where applicable) and the `iss` value in the Authorization response \[[RFC9207](#RFC9207)\].[¶](#section-4-2.3)

The following aspects of \[[FAPI2_Security_Profile](#FAPI2_Security_Profile)\] are further profiled:[¶](#section-4-3)

-   Sender-constrained access token: MUST support DPoP as defined in \[[RFC9449](#RFC9449)\]. Note that this requires Wallets to be prepared to handle the `DPoP-Nonce` HTTP response header from the Credential Issuer\'s Nonce Endpoint, as well as from other applicable endpoints of the Credential Issuer and Authorization Server.[¶](#section-4-4.1)

The following aspects of \[[FAPI2_Security_Profile](#FAPI2_Security_Profile)\] do not apply to this specification:[¶](#section-4-5)

-   Client authentication: Wallet Attestation as defined in [Section 4.4.1](#wallet-attestation) can be used.[¶](#section-4-6.1)
-   Pushed Authorization Requests (PAR): Only required when using the Authorization Endpoint as defined in Section 5 of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\].[¶](#section-4-6.2)
-   Cryptography and secrets: [Section 7](#crypto-suites) overrides the requirements in Section 5.4.1 clause 1.[¶](#section-4-6.3)

Note that some optional parts of \[[FAPI2_Security_Profile](#FAPI2_Security_Profile)\] are not applicable when using only OpenID for Verifiable Credential Issuance, e.g., MTLS or OpenID Connect.[¶](#section-4-7)

Ecosystems SHOULD clearly indicate whether the Wallets and the Issuers need to support Issuer-initiated, Wallet-initiated Issuance or both, including how to send Credential Offer. If Issuer-initiated flows are supported, they MUST use the Credential Offer as defined in Section 4.1 of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\].[¶](#section-4-8)

Note that Ecosystems that aim for a stronger separation between the different Issuers and Wallets are expected to prefer the Issuer-initiated issuance flows and those with stronger integration into wallets (more wallet-centric Ecosystems) will likely prefer the Wallet-initiated Issuance.[¶](#section-4-9)

If batch issuance is supported, the Wallet SHOULD use it rather than making consecutive requests for a single Credential of the same Credential Dataset. The Issuer MUST indicate whether batch issuance is supported by including or omitting the `batch_credential_issuance` metadata parameter. The Issuer's decision may be influenced by various factors, including, but not limited to, trust framework requirements, regulatory constraints, applicable laws or internal policies.[¶](#section-4-10)

Additional requirements for OpenID4VCI are defined in [Section 7](#crypto-suites) and [Section 8](#hash-algorithms).[¶](#section-4-11)

### [4.1.](#section-4.1) [Issuer Metadata](#name-issuer-metadata)

The Authorization Server MUST support metadata according to \[[RFC8414](#RFC8414)\].[¶](#section-4.1-1)

The Credential Issuer MUST support metadata retrieval according to Section 12.2.2 of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\]. The Credential Issuer metadata MUST include a scope for every Credential Configuration it supports.[¶](#section-4.1-2)

When Ecosystem policies require Issuer Authentication to a higher level than possible with TLS alone, signed Credential Issuer Metadata as specified in Section 11.2.3 in \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] MUST be supported by both the Wallet and the Issuer. Key resolution to validate the signed Issuer Metadata MUST be supported using the `x5c` JOSE header parameter as defined in \[[RFC7515](#RFC7515)\]. In this case, the X.509 certificate of the trust anchor MUST NOT be included in the `x5c` JOSE header of the signed request. The X.509 certificate signing the request MUST NOT be self-signed.[¶](#section-4.1-3)

Wallets that render images provided by the Credential Issuer in its metadata defined in Section 12.2.4 of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] (e.g., the logo of a specific credential) have certain requirements. Such wallets MUST support both the SVG and PNG formats. They also MUST support images conveyed through both data URIs and HTTPS URLs.[¶](#section-4.1-4)

If the Issuer supports Credential Configurations that require key binding, as indicated by the presence of `cryptographic_binding_methods_supported`, the `nonce_endpoint` MUST be present in the Credential Issuer Metadata.[¶](#section-4.1-5)

### [4.2.](#section-4.2) [Credential Offer](#name-credential-offer)

-   The Grant Type `authorization_code` MUST be supported as defined in Section 4.1.1 in \[[OIDF.OID4VCI](#OIDF.OID4VCI)\][¶](#section-4.2-1.1)
-   For Grant Type `authorization_code`, the Issuer MUST include a scope value in order to allow the Wallet to identify the desired Credential Type. The Wallet MUST use that value in the `scope` Authorization parameter.[¶](#section-4.2-1.2)
-   As a way to invoke the Wallet the custom URL scheme `haip-vci://` MAY be supported. Implementations MAY support other ways to invoke Wallets as agreed upon by trust frameworks/Ecosystems/jurisdictions, including but not limited to using other custom URL schemes or claimed \"https\" scheme URIs.[¶](#section-4.2-1.3)

Note: The Authorization Code flow does not require a Credential Offer from the Issuer to the Wallet. However, it is included in the feature set to allow for Issuer initiated Credential issuance.[¶](#section-4.2-2)

Both Issuer and Wallet MUST support Credential Offer in both same-device and cross-device flows.[¶](#section-4.2-3)

### [4.3.](#section-4.3) [Authorization Endpoint](#name-authorization-endpoint)

-   Wallets MUST authenticate themselves at the PAR endpoint using the same rules as defined in [Section 4.4](#token-endpoint) for client authentication at the token endpoint.[¶](#section-4.3-1.1)
-   MUST use the `scope` parameter to communicate Credential Type(s) to be issued. The scope value MUST map to a specific Credential Type. The scope value may be pre-agreed, obtained from the Credential Offer, or the Credential Issuer Metadata.[¶](#section-4.3-1.2)

### [4.4.](#section-4.4) [Token Endpoint](#name-token-endpoint)

-   Refresh tokens are RECOMMENDED to be supported for Credential refresh. For details, see Section 13.5 in \[[OIDF.OID4VCI](#OIDF.OID4VCI)\].[¶](#section-4.4-1.1)

Note: Issuers SHOULD consider how long a refresh token is allowed to be used to refresh a credential, as opposed to starting the issuance flow from the beginning. For example, if the User is trying to refresh a Credential more than a year after its original issuance, the usage of the refresh tokens is NOT RECOMMENDED.[¶](#section-4.4-2)

#### [4.4.1.](#section-4.4.1) [Wallet Attestation](#name-wallet-attestation)

Wallets MUST use, and Issuers MUST require, an OAuth2 Client authentication mechanism at OAuth2 Endpoints that support client authentication (such as the PAR and Token Endpoints).[¶](#section-4.4.1-1)

Ecosystems that desire wallet-issuer interoperability on the level of Wallet Attestations SHOULD require Wallets to support the authentication mechanism and Wallet Attestation format specified in Appendix E of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\]. When doing so, they might need to define additional Ecosystem-specific claims contained in the attestation. Alternatively, Ecosystems MAY choose to rely on other Wallet Attestation formats.[¶](#section-4.4.1-2)

Additional rules apply when using the format defined in Appendix E of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\]:[¶](#section-4.4.1-3)

-   the public key certificate, and optionally a trust certificate chain excluding the trust anchor, used to validate the signature on the Wallet Attestation MUST be included in the `x5c` JOSE header of the Client Attestation JWT[¶](#section-4.4.1-4.1)
-   Wallet Attestations MUST NOT be reused across different Issuers. They MUST NOT introduce a unique identifier specific to a single Wallet instance. The subject claim for the Wallet Attestation MUST be a value that is shared by all Wallet instances using the present type of wallet implementation. See section 15.4.4 of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] for details on the Wallet Attestation subject.[¶](#section-4.4.1-4.2)
-   if applicable, the `client_id` value in the PAR request MUST be the string in the `sub` value in the client attestation JWT.[¶](#section-4.4.1-4.3)
-   Wallets MUST perform client authentication with the Wallet Attestation at OAuth2 Endpoints that support client authentication.[¶](#section-4.4.1-4.4)

### [4.5.](#section-4.5) [Credential Endpoint](#name-credential-endpoint)

#### [4.5.1.](#section-4.5.1) [Key Attestation](#name-key-attestation)

Wallets MUST support key attestations. Ecosystems that desire wallet-issuer interoperability on the level of key attestations SHOULD require Wallets to support the format specified in Appendix D of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\], in combination with the following proof types:[¶](#section-4.5.1-1)

-   `jwt` proof type using `key_attestation`[¶](#section-4.5.1-2.1)
-   `attestation` proof type[¶](#section-4.5.1-2.2)

When using the format specified in Appendix D of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\]:[¶](#section-4.5.1-3)

-   The public key used to validate the signature on the key attestation MUST be included in the `x5c` JOSE header of the key attestation[¶](#section-4.5.1-4.1)
-   The X.509 certificate of the trust anchor MUST NOT be included in the `x5c` JOSE header of the key attestation.[¶](#section-4.5.1-4.2)
-   The X.509 certificate signing the key attestation MUST NOT be self-signed.[¶](#section-4.5.1-4.3)
-   The X.509 certificate profiles to be used are out of scope of this specification.[¶](#section-4.5.1-4.4)

Alternatively, Ecosystems MAY choose to rely on other key attestation formats, meaning they would need to use a proof type other than `attestation`, define a new proof type, or expand the `jwt` proof type to support other key attestation formats.[¶](#section-4.5.1-5)

If batch issuance is used and the Credential Issuer has indicated (via `cryptographic_binding_methods_supported` metadata parameter) that cryptographic holder binding is required, all public keys used in Credential Request SHOULD be attested within a single key attestation.[¶](#section-4.5.1-6)

## [5.](#section-5) [OpenID for Verifiable Presentations](#name-openid-for-verifiable-prese)

The following requirements apply to OpenID for Verifiable Presentations, irrespective of the flow and Credential Format:[¶](#section-5-1)

-   The Wallet and Verifier MUST support at least one of the following Credential Format Profiles defined in [Section 6](#vc-profiles): IETF SD-JWT VC or ISO mdoc. Ecosystems SHOULD clearly indicate which of these formats, IETF SD-JWT VC, ISO mdoc, or both, are required to be supported.[¶](#section-5-2.1)
-   The Response type MUST be `vp_token`.[¶](#section-5-2.2)
-   For signed requests, the Verifier MUST use, and the Wallet MUST accept the Client Identifier Prefix `x509_hash` as defined in Section 5.9.3 of \[[OIDF.OID4VP](#OIDF.OID4VP)\]. The X.509 certificate of the trust anchor MUST NOT be included in the `x5c` JOSE header of the signed request. The X.509 certificate signing the request MUST NOT be self-signed. X.509 certificate profiles to be used with `x509_hash` are out of scope of this specification.[¶](#section-5-2.3)
-   The DCQL query and response MUST be used as defined in Section 6 of \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-5-2.4)
-   Response encryption MUST be performed as specified in [Section 8.3](https://openid.net/specs/openid-4-verifiable-presentations-1_0.html) of \[[OIDF.OID4VP](#OIDF.OID4VP)\]. The JWE `alg` (algorithm) header parameter (see [Section 4.1.1](https://rfc-editor.org/rfc/rfc7516) of \[[RFC7516](#RFC7516)\]) value `ECDH-ES` (as defined in [Section 4.6](https://rfc-editor.org/rfc/rfc7518) of \[[RFC7518](#RFC7518)\]), with key agreement utilizing keys on the `P-256` curve (see [Section 6.2.1.1](https://rfc-editor.org/rfc/rfc7518) of \[[RFC7518](#RFC7518)\]) MUST be supported. The JWE `enc` (encryption algorithm) header parameter (see [Section 4.1.2](https://rfc-editor.org/rfc/rfc7516) of \[[RFC7516](#RFC7516)\]) values `A128GCM` and `A256GCM` (as defined in [Section 5.3](https://rfc-editor.org/rfc/rfc7518) of \[[RFC7518](#RFC7518)\]) MUST be supported by Verifiers. Wallets MUST support `A128GCM` or `A256GCM`, or both. If both are supported, the Wallet SHOULD use `A256GCM` for the JWE `enc`. Verifiers MUST list both `A128GCM` and `A256GCM` in `encrypted_response_enc_values_supported` in their client metadata.[¶](#section-5-2.5)
-   Verifiers MUST supply ephemeral encryption public keys specific to each Authorization Request passed via client metadata as specified in Section 8.3 of \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-5-2.6)
-   The Authority Key Identifier (`aki`)-based Trusted Authority Query (`trusted_authorities`) for DCQL, as defined in section 6.1.1.1 of \[[OIDF.OID4VP](#OIDF.OID4VP)\], MUST be supported. Note that the Authority Key Identifiers mechanism can be used to support multiple X.509-based trust mechanisms, such as ISO mDL VICAL (as introduced in \[[ISO.18013-5](#ISO.18013-5)\]) or ETSI Trusted Lists \[[ETSI.TL](#ETSI.TL)\]. This is achieved by collecting the relevant X.509 certificates for the trusted Issuers and including the encoded Key Identifiers from the certificates in the `aki` array .[¶](#section-5-2.7)

Additional requirements for OpenID4VP are defined in [Section 5.1](#oid4vp-redirects), [Section 5.2](#oid4vp-dc-api), [Section 5.3](#oid4vp-credential-formats), [Section 7](#crypto-suites) and [Section 8](#hash-algorithms).[¶](#section-5-3)

Note that while this specification does not define profiles for X.509 certificates used in Verifier authentication (e.g., with the `x509_hash` Client Identifier Prefix), Ecosystems are encouraged to select suitable certificate issuing policies and certificate profiles (for example, an mDL Ecosystem can use the Reader Authentication Certificate profile defined in Annex B of ISO/IEC 18013-5 with `x509_hash`), or define new ones if there is a good reason to do so. Such policies and profiles MAY specify how information in the certificate corresponds to information in the presentation flows. For example, an Ecosystem might require that the Wallet verifies that the `redirect_uri`, `response_uri`, `origin`, or `expected_origin` request parameters match with information contained in the Verifier\'s end-entity certificate (e.g., its DNS name).[¶](#section-5-4)

### [5.1.](#section-5.1) [OpenID for Verifiable Presentations via Redirects](#name-openid-for-verifiable-presen)

The following requirements apply to OpenID for Verifiable Presentations via redirects:[¶](#section-5.1-1)

-   As a way to invoke the Wallet, the custom URL scheme `haip-vp://` MAY be supported by the Wallet and the Verifier. Implementations MAY support other ways to invoke the Wallets as agreed upon by trust frameworks/Ecosystems/jurisdictions, including but not limited to using other custom URL schemes or claimed \"https\" scheme URIs.[¶](#section-5.1-2.1)

-   Signed Authorization Requests MUST be used by utilizing JWT-Secured Authorization Request (JAR) \[[RFC9101](#RFC9101)\] with the `request_uri` parameter.[¶](#section-5.1-2.2)

-   Response encryption MUST be used by utilizing response mode `direct_post.jwt`, as defined in Section 8.3 of \[[OIDF.OID4VP](#OIDF.OID4VP)\]. Security considerations in Section 14.3 of \[[OIDF.OID4VP](#OIDF.OID4VP)\] MUST be applied.[¶](#section-5.1-2.3)

-   Verifiers and Wallets MUST support the \"same-device\" flow. Verifiers are RECOMMENDED to use only the \"same-device\" flow unless the Verifier does not rely on session binding for phishing resistance, e.g. in a proximity scenario. If \"same-device\" flow is used, then:[¶](#section-5.1-2.4.1)

    -   Verifiers MUST include `redirect_uri` in the HTTP response to the Wallet\'s HTTP POST to the `response_uri`, as defined in Section 8.2 of \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-5.1-2.4.2.1)
    -   Wallets MUST follow the redirect to `redirect_uri`.[¶](#section-5.1-2.4.2.2)
    -   Verifiers MUST reject presentations if Wallets do not follow the redirect back or the redirect back arrives in a different user session to the one the request was initiated in.[¶](#section-5.1-2.4.2.3)
    -   Implementation considerations can be found in Section 13.3 of \[[OIDF.OID4VP](#OIDF.OID4VP)\] and security considerations in Section 14.2 of \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-5.1-2.4.2.4)

### [5.2.](#section-5.2) [OpenID for Verifiable Presentations via W3C Digital Credentials API](#name-openid-for-verifiable-present)

The following requirements apply to OpenID for Verifiable Presentations via the W3C Digital Credentials API:[¶](#section-5.2-1)

-   The Wallet MUST support Wallet Invocation via the W3C Digital Credentials API or an equivalent platform API. The Verifier MUST use Wallet Invocation via the W3C Digital Credentials API or an equivalent platform API.[¶](#section-5.2-2.1)
-   The Wallet MUST support the Response Mode `dc_api.jwt`. The Verifier MUST use the Response Mode `dc_api.jwt`.[¶](#section-5.2-2.2)
-   The Verifier and Wallet MUST use Appendix A in \[[OIDF.OID4VP](#OIDF.OID4VP)\] that defines how to use OpenID4VP over the W3C Digital Credentials API.[¶](#section-5.2-2.3)
-   The Wallet MUST support unsigned, signed, and multi-signed requests as defined in Appendices A.3.1 and A.3.2 of \[[OIDF.OID4VP](#OIDF.OID4VP)\]. The Verifier MUST support at least one of these options.[¶](#section-5.2-2.4)

Note that unsigned requests depend on the origin information provided by the platform and the web PKI for request integrity protection and to authenticate the Verifier. Signed requests introduce a separate layer for request integrity protection and Verifier authentication that can be validated by the Wallet.[¶](#section-5.2-3)

### [5.3.](#section-5.3) [Requirements specific to Credential Formats](#name-requirements-specific-to-cr)

#### [5.3.1.](#section-5.3.1) [ISO Mobile Documents or mdocs (ISO/IEC 18013 and ISO/IEC 23220 series)](#name-iso-mobile-documents-or-mdo)

The following requirements apply to all OpenID4VP flows when the mdoc Credential Format is used (as defined in Appendix B.2. of \[[OIDF.OID4VP](#OIDF.OID4VP)\]):[¶](#section-5.3.1-1)

-   The Credential Format identifier MUST be `mso_mdoc`.[¶](#section-5.3.1-2.1)
-   When multiple ISO mdocs are being returned, each ISO mdoc MUST be returned in a separate `DeviceResponse` (as defined in 8.3.2.1.2.2 of \[[ISO.18013-5](#ISO.18013-5)\]), each matching to a respective DCQL query. Therefore, the resulting `vp_token` contains multiple `DeviceResponse` instances.[¶](#section-5.3.1-2.2)
-   The Credential Issuer MAY include the MSO revocation mechanism in the issued mdoc. When doing so, it MUST use one of the mechanisms defined in ISO/IEC 18013-5 (\[[ISO.18013-5.second.edition](#ISO.18013-5.second.edition)\]).[¶](#section-5.3.1-2.3)

#### [5.3.2.](#section-5.3.2) [IETF SD-JWT VC](#name-ietf-sd-jwt-vc)

The following requirements apply to all OpenID4VP flows when the SD-JWT VC Credential Format is used:[¶](#section-5.3.2-1)

-   The Credential Format identifier MUST be `dc+sd-jwt`.[¶](#section-5.3.2-2.1)

## [6.](#section-6) [OpenID4VC Credential Format Profiles](#name-openid4vc-credential-format)

Credential Format Profiles are defined as follows:[¶](#section-6-1)

-   IETF SD-JWT VCs (as specified in \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\]), subject to the additional requirements defined in [Section 6.1](#sd-jwt-vc):[¶](#section-6-2.1.1)

    -   \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] - Appendix A.3[¶](#section-6-2.1.2.1)
    -   \[[OIDF.OID4VP](#OIDF.OID4VP)\] - Appendix B.3[¶](#section-6-2.1.2.2)

-   ISO mdocs:[¶](#section-6-2.2.1)

    -   \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] - Appendix A.2[¶](#section-6-2.2.2.1)
    -   \[[OIDF.OID4VP](#OIDF.OID4VP)\] - Appendix B.2[¶](#section-6-2.2.2.2)

### [6.1.](#section-6.1) [IETF SD-JWT VC Profile](#name-ietf-sd-jwt-vc-profile)

This specification defines the following additional requirements for IETF SD-JWT VCs as defined in \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\].[¶](#section-6.1-1)

-   Compact serialization MUST be supported as defined in \[[RFC9901](#RFC9901)\]. JSON serialization MAY be supported.[¶](#section-6.1-2.1)
-   It is RECOMMENDED that Issuers limit the validity period when issuing SD-JWT VC. When doing so, the Issuer MUST use an `exp` claim, a `status` claim, or both.[¶](#section-6.1-2.2)
-   The `cnf` claim \[[RFC7800](#RFC7800)\] MUST conform to the definition given in \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\]. Implementations conforming to this specification MUST include the JSON Web Key \[[RFC7517](#RFC7517)\] in the `jwk` member if the corresponding Credential Configuration requires cryptographic holder binding.[¶](#section-6.1-2.3)
-   The `status` claim, if present, MUST contain `status_list` as defined in \[[I-D.ietf-oauth-status-list](#I-D.ietf-oauth-status-list)\][¶](#section-6.1-2.4)
-   The public key used to validate the signature on the Status List Token defined in \[I-D.ietf-oauth-status-list\] MUST be included in the `x5c` JOSE header of the Token. The X.509 certificate of the trust anchor MUST NOT be included in the `x5c` JOSE header of the Status List Token. The X.509 certificate signing the request MUST NOT be self-signed.[¶](#section-6.1-2.5)

Each Credential MUST have its own unique, unpredictable status list index, even when multiple Credentials reference the same status list URI (see section 13.2 of \[[I-D.ietf-oauth-status-list](#I-D.ietf-oauth-status-list)\]). Refer to section 12.5 of \[[I-D.ietf-oauth-status-list](#I-D.ietf-oauth-status-list)\] for additional privacy considerations on unlinkability.[¶](#section-6.1-3)

Note: For guidance on preventing linkability by colluding parties, such as Issuer/Verifier pairs, multiple Verifiers, or repeated interactions with the same Verifier, see Section 15.4.1 of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] and Section 15.5 of \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-6.1-4)

Note: If there is a requirement to communicate information about the verification status and identity assurance data of the claims about the subject, the syntax defined by \[[OIDF.ekyc-ida](#OIDF.ekyc-ida)\] SHOULD be used. It is up to each jurisdiction and Ecosystem, whether to require it to the implementers of this specification.[¶](#section-6.1-5)

Note: If there is a requirement to provide the Subject's identifier assigned and maintained by the Issuer, the `sub` claim MAY be used. There is no requirement for a binding to exist between the `sub` and `cnf` claims. See the Implementation Considerations section in \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\].[¶](#section-6.1-6)

Note: In some Credential Types, it is not desirable to include an expiration date (e.g., diploma attestation). Therefore, this specification leaves its inclusion to the Issuer, or the body defining the respective Credential Type.[¶](#section-6.1-7)

#### [6.1.1.](#section-6.1.1) [Issuer identification and key resolution to validate an issued Credential](#name-issuer-identification-and-k)

This specification mandates the support for X.509 certificate-based key resolution to validate the issuer signature of an SD-JWT VC. This MUST be supported by all entities (Issuer, Wallet, Verifier). The SD-JWT VC MUST contain the credential issuer\'s signing certificate along with a trust chain in the `x5c` JOSE header parameter as described in section 3.5 of \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\]. The X.509 certificate of the trust anchor MUST NOT be included in the `x5c` JOSE header of the SD-JWT VC. The X.509 certificate signing the request MUST NOT be self-signed.[¶](#section-6.1.1-1)

##### [6.1.1.1.](#section-6.1.1.1) [Cryptographic Holder Binding between VC and VP](#name-cryptographic-holder-bindin)

-   If the credential has cryptographic holder binding, a KB-JWT, as defined in \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\], MUST always be present when presenting an SD-JWT VC.[¶](#section-6.1.1.1-1.1)

## [7.](#section-7) [Requirements for Digital Signatures](#name-requirements-for-digital-si)

Issuers, Verifiers, and Wallets MUST, at a minimum, support ECDSA with P-256 and SHA-256 (JOSE algorithm identifier `ES256`; COSE algorithm identifier `-7` or `-9`, as applicable) for the purpose of validating the following:[¶](#section-7-1)

-   Issuers[¶](#section-7-2.1.1)

    -   Wallet Attestations (including PoP) when Appendix E of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] is used.[¶](#section-7-2.1.2.1)
    -   Key Attestations when Appendix D of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] is used.[¶](#section-7-2.1.2.2)
    -   `jwt` proof type as specified in Appendix E of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\].[¶](#section-7-2.1.2.3)

-   Verifiers[¶](#section-7-2.2.1)

    -   the signature of the Verifiable Presentation, e.g., KB-JWT of an SD-JWT VC, or `deviceSignature` CBOR structure in case of ISO mdocs. Verifiers are assumed to determine in advance the cryptographic suites supported by the Ecosystem, e.g. mDL Issuers/Verifiers implementing ISO mdocs.[¶](#section-7-2.2.2.1)
    -   the status information of the Verifiable Credential or Wallet Attestation.[¶](#section-7-2.2.2.2)

-   Wallets[¶](#section-7-2.3.1)

    -   signed presentation requests.[¶](#section-7-2.3.2.1)
    -   signed Issuer metadata.[¶](#section-7-2.3.2.2)

Ecosystem-specific profiles of this specification MAY mandate additional cryptographic suites.[¶](#section-7-3)

When using this specification alongside other crypto suites, each entity SHOULD make it explicit in its metadata which other algorithms and key types are supported for the cryptographic operations.[¶](#section-7-4)

## [8.](#section-8) [Hash Algorithms](#name-hash-algorithms)

The hash algorithm SHA-256 MUST be supported by all the entities to generate and validate the digests in the IETF SD-JWT VC and ISO mdoc.[¶](#section-8-1)

Ecosystem-specific profiles of this specification MAY mandate additional hashing algorithms.[¶](#section-8-2)

When using this specification alongside other hash algorithms, each entity SHOULD make it explicit in its metadata which other algorithms are supported.[¶](#section-8-3)

## [9.](#section-9) [Implementation Considerations](#name-implementation-consideratio)

### [9.1.](#section-9.1) [Requirements for browser/OS support of specific features](#name-requirements-for-browser-os)

This specification relies on certain prerequisites, such as browser or operating system support for specific features. When these prerequisites are mandatory for a flow (e.g., the W3C Digital Credentials API or an equivalent platform API), an implementer might be unable to support that flow due to factors beyond their control. In other cases (e.g., custom URL schemes), the prerequisites are optional, allowing implementers to achieve the same flow through alternative mechanisms.[¶](#section-9.1-1)

### [9.2.](#section-9.2) [Interoperable Key Attestations](#name-interoperable-key-attestati)

Wallet implementations using the key attestation format specified in Appendix D of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] might need to utilize a transformation (backend) service to create such attestations based on data as provided in other formats by the respective platform or secure key management module. The dependency on such a service might impact the availability of the wallet app as well as the performance of the issuance process. This could be mitigated by creating keys and obtaining the respective key attestations in advance.[¶](#section-9.2-1)

### [9.3.](#section-9.3) [Ecosystem Implementation Considerations](#name-ecosystem-implementation-co)

This specification intentionally leaves certain extensions for Ecosystems to define, in order to enable broad compatibility across differing or even conflicting requirements. Below are the extension points listed in this specification:[¶](#section-9.3-1)

-   Which flow(s) to adopt: presentation, issuance, or both (see [Section 3](#scope))[¶](#section-9.3-2.1)
-   For presentation, whether to use the W3C Digital Credentials API, Redirects with custom URL schemes, and/or Redirects with claimed `https` scheme URIs (see [Section 3](#scope))[¶](#section-9.3-2.2)
-   Which Credential Format to support across issuance and presentation (see [Section 3](#scope))[¶](#section-9.3-2.3)
-   Whether to use Signed Issuer Metadata or not (see [Section 4.1](#issuer-metadata))[¶](#section-9.3-2.4)
-   How to make a Credential Offer available to the Wallet (see [Section 4.2](#credential-offer))[¶](#section-9.3-2.5)
-   Which Key Attestation format to use (see [Section 4.5.1](#key-attestation))[¶](#section-9.3-2.6)
-   Which Wallet Attestation format to use (see [Section 4.4.1](#wallet-attestation))[¶](#section-9.3-2.7)
-   Which X.509 certificate profile to use (see [Section 5](#openid-for-verifiable-presentations), [Section 4.4.1](#wallet-attestation) and [Section 4.5.1](#key-attestation))[¶](#section-9.3-2.8)
-   Support or restriction of additional cryptographic suites and hash algorithms (see [Section 7](#crypto-suites))[¶](#section-9.3-2.9)

#### [9.3.1.](#section-9.3.1) [Non-normative Examples of Ecosystem-specific Extensions of this Specification](#name-non-normative-examples-of-e)

Below are two non-normative examples illustrating how an Ecosystem may define the above elements to achieve its specific goals and preferences.[¶](#section-9.3.1-1)

##### [9.3.1.1.](#section-9.3.1.1) [Example 1: Baseline Interoperability without pre-existing relationships](#name-example-1-baseline-interope)

An Ecosystem that prioritizes interoperability among all Wallets, Issuers and Verifiers, without requiring any pre-existing relationships, could define the following Ecosystem-specific extensions of this specification:[¶](#section-9.3.1.1-1)

-   Use this specification for both presentation and issuance with the following requirements:[¶](#section-9.3.1.1-2.1.1)

    -   No additional cryptographic suites and hash algorithms are defined.[¶](#section-9.3.1.1-2.1.2.1)
    -   For each Credential, Wallets support both mdoc and sd-jwt-vc Credential Formats, Issuers have a choice to issue in either format, and Verifiers accept the Credential Format that the Issuer of a requested Credential supports.[¶](#section-9.3.1.1-2.1.2.2)

-   For issuance, the following requirements apply:[¶](#section-9.3.1.1-2.2.1)

    -   Issuers use and Wallets support unsigned Issuer Metadata.[¶](#section-9.3.1.1-2.2.2.1)
    -   Wallets register for the `haip-vci://` custom scheme, where possible. This custom scheme is also used to communicate Credential Offer.[¶](#section-9.3.1.1-2.2.2.2)
    -   Wallets and Issuers both support Key Attestations in the format specified in Appendix D of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\]. Both `jwt` proof type using `key_attestation` and `attestation` proof type are supported.[¶](#section-9.3.1.1-2.2.2.3)
    -   Wallets and Issuers both support Wallet Attestations in the format specified in Appendix E of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] and [Section 4.4.1](#wallet-attestation) of this specification.[¶](#section-9.3.1.1-2.2.2.4)

-   for presentation, the following requirements apply:[¶](#section-9.3.1.1-2.3.1)

    -   Wallets use DC API where possible and when they have credentials available. As a fallback mechanism when DC API is not available, Wallets register for the `haip-vp://` custom scheme, where possible.[¶](#section-9.3.1.1-2.3.2.1)
    -   No additional X.509 certificate profile is defined.[¶](#section-9.3.1.1-2.3.2.2)

Making these choices maximizes interoperability between the parties in the Ecosystem while minimizing the burden on Issuers and Verifiers. This comes at the expense of an increased burden on Wallets as well as the potential privacy and security issues in [Section 11.1](#interop-key-attestations).[¶](#section-9.3.1.1-3)

##### [9.3.1.2.](#section-9.3.1.2) [Example 2: Achieving Compatibility with Existing Deployments of ISO/IEC 18013-5](#name-example-2-achieving-compati)

An Ecosystem that prioritizes achieving compatibility with existing deployments could define the following Ecosystem-specific extensions of this specification:[¶](#section-9.3.1.2-1)

-   Use this specification only for presentation with the following requirements:[¶](#section-9.3.1.2-2.1.1)

    -   Wallets and Verifiers support only the mdoc Credential Format.[¶](#section-9.3.1.2-2.1.2.1)
    -   Wallets register and use the `haip-vp://` custom scheme, where possible.[¶](#section-9.3.1.2-2.1.2.2)
    -   As X.509 certificate profile, Wallets and Verifiers use the Reader Authentication Certificate profile defined in Annex B of \[[ISO.18013-5](#ISO.18013-5)\].[¶](#section-9.3.1.2-2.1.2.3)
    -   Verifiers support all curves from Cipher Suite 1 listed in table 22 of \[[ISO.18013-5](#ISO.18013-5)\].[¶](#section-9.3.1.2-2.1.2.4)
    -   Verifiers support all hash algorithms listed in table 21 of \[[ISO.18013-5](#ISO.18013-5)\].[¶](#section-9.3.1.2-2.1.2.5)

Making these choices ensures interoperability at the increased cost on the Verifier.[¶](#section-9.3.1.2-3)

### [9.4.](#section-9.4) [Pre-Final Specifications](#name-pre-final-specifications)

Implementers should be aware that this specification uses several specifications that are not yet final specifications. Those specifications are:[¶](#section-9.4-1)

-   SD-JWT-based Verifiable Credentials (SD-JWT VC) draft -13 \[[I-D.ietf-oauth-sd-jwt-vc](#I-D.ietf-oauth-sd-jwt-vc)\][¶](#section-9.4-2.1)
-   Token Status List draft -14 \[[I-D.ietf-oauth-status-list](#I-D.ietf-oauth-status-list)\][¶](#section-9.4-2.2)

While breaking changes to the specifications referenced in this specification are not expected, should they occur, implementations compliant with this specification should continue to use the specifically referenced versions above in preference to the final versions, unless updated by a profile or new version of this specification.[¶](#section-9.4-3)

Note that specification versions mentioned in this specification overwrite the versions previously mentioned in \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] and \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-9.4-4)

## [10.](#section-10) [Security Considerations](#name-security-considerations)

Note that security considerations for OpenID for Verifiable Credential Issuance are defined in Section 13 of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] and for OpenID for Verifiable Presentations in Section 14 (for redirect based flows) or Section A.5 (for DC API) of \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-10-1)

### [10.1.](#section-10.1) [Incomplete or Incorrect Implementations of the Specifications and Conformance Testing](#name-incomplete-or-incorrect-imp)

To achieve the full security benefits, it is important that the implementation of this specification, and the underlying specifications, are both complete and correct.[¶](#section-10.1-1)

The OpenID Foundation provides tools that can be used to confirm that an implementation is correct and conformant:[¶](#section-10.1-2)

<https://openid.net/certification/conformance-testing-for-openid-for-verifiable-credential-issuance/>[¶](#section-10.1-3)

<https://openid.net/certification/conformance-testing-for-openid-for-verifiable-presentations/>[¶](#section-10.1-4)

### [10.2.](#section-10.2) [Key sizes](#name-key-sizes)

Implementers need to ensure appropriate key sizes are used. Guidance can be found in, for example, \[[NIST.SP.800-131A](#NIST.SP.800-131A)\], \[[NIST.SP.800-57](#NIST.SP.800-57)\], \[[BSI.TR-02102-1](#BSI.TR-02102-1)\], or \[[ECCG.ACM2](#ECCG.ACM2)\].[¶](#section-10.2-1)

## [11.](#section-11) [Privacy Considerations](#name-privacy-considerations)

Note that privacy considerations for OpenID for Verifiable Credential Issuance are defined in Section 15 of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] and for OpenID for Verifiable Presentations in Section 15 (for redirect based flows) or Section A.6 (for DC API) of \[[OIDF.OID4VP](#OIDF.OID4VP)\].[¶](#section-11-1)

### [11.1.](#section-11.1) [Interoperable Key Attestations](#name-interoperable-key-attestatio)

Wallet implementations using the key attestation format specified in Appendix D of \[[OIDF.OID4VCI](#OIDF.OID4VCI)\] might need to utilize a transformation (backend) service to create such attestations based on data as provided in other formats by the respective platform or secure key management module. Such a backend service MUST be designed considering the privacy of its users. For example, the service could be stateless and just perform the transformation of the attestation data without binding the process in any way to a unique user identifier.[¶](#section-11.1-1)

## [12.](#section-12) [Normative References](#name-normative-references)

\[FAPI2_Security_Profile\]
:   Fett, D., Tonge, D., and J. Heenan, \"FAPI 2.0 Security Profile\", 22 February 2025, \<<https://openid.net/specs/fapi-security-profile-2_0.html>\>.
:   

\[I-D.ietf-oauth-sd-jwt-vc\]
:   Terbu, O., Fett, D., and B. Campbell, \"SD-JWT-based Verifiable Credentials (SD-JWT VC)\", Work in Progress, Internet-Draft, draft-ietf-oauth-sd-jwt-vc-13, 6 November 2025, \<<https://datatracker.ietf.org/doc/html/draft-ietf-oauth-sd-jwt-vc-13>\>.
:   

\[I-D.ietf-oauth-status-list\]
:   Looker, T., Bastian, P., and C. Bormann, \"Token Status List (TSL)\", Work in Progress, Internet-Draft, draft-ietf-oauth-status-list-14, 10 December 2025, \<<https://datatracker.ietf.org/doc/html/draft-ietf-oauth-status-list-14>\>.
:   

\[ISO.18013-5\]
:   ISO/IEC JTC 1/SC 17 Cards and security devices for personal identification, \"ISO/IEC 18013-5:2021 Personal identification --- ISO-compliant driving license --- Part 5: Mobile driving license (mDL) application\", 2021, \<<https://www.iso.org/standard/69084.html>\>.
:   

\[ISO.18013-5.second.edition\]
:   ISO/IEC JTC 1/SC 17 Cards and security devices for personal identification, \"ISO/IEC 18013-5:xxxx Personal identification --- ISO-compliant driving license --- Part 5: Mobile driving license (mDL) application edition 2\", \<<https://www.iso.org/standard/91081.html>\>.
:   

\[OIDF.OID4VCI\]
:   Lodderstedt, T., Yasuda, K., Looker, T., and P. Bastian, \"OpenID for Verifiable Credential Issuance 1.0\", 16 September 2025, \<<https://openid.net/specs/openid-4-verifiable-credential-issuance-1_0.html>\>.
:   

\[OIDF.OID4VP\]
:   Terbu, O., Lodderstedt, T., Yasuda, K., Fett, D., and J. Heenan, \"OpenID for Verifiable Presentations 1.0\", 9 July 2025, \<<https://openid.net/specs/openid-4-verifiable-presentations-1_0.html>\>.
:   

\[OIDF.ekyc-ida\]
:   yes, Fett, D., Haine, M., Pulido, A., Lehmann, K., and K. Koiwai, \"OpenID Connect for Identity Assurance 1.0\", 1 October 2024, \<<https://openid.net/specs/openid-connect-4-identity-assurance-1_0.html>\>.
:   

\[RFC2119\]
:   Bradner, S., \"Key words for use in RFCs to Indicate Requirement Levels\", BCP 14, RFC 2119, DOI 10.17487/RFC2119, March 1997, \<<https://www.rfc-editor.org/info/rfc2119>\>.
:   

\[RFC7515\]
:   Jones, M., Bradley, J., and N. Sakimura, \"JSON Web Signature (JWS)\", RFC 7515, DOI 10.17487/RFC7515, May 2015, \<<https://www.rfc-editor.org/info/rfc7515>\>.
:   

\[RFC7516\]
:   Jones, M. and J. Hildebrand, \"JSON Web Encryption (JWE)\", RFC 7516, DOI 10.17487/RFC7516, May 2015, \<<https://www.rfc-editor.org/info/rfc7516>\>.
:   

\[RFC7517\]
:   Jones, M., \"JSON Web Key (JWK)\", RFC 7517, DOI 10.17487/RFC7517, May 2015, \<<https://www.rfc-editor.org/info/rfc7517>\>.
:   

\[RFC7518\]
:   Jones, M., \"JSON Web Algorithms (JWA)\", RFC 7518, DOI 10.17487/RFC7518, May 2015, \<<https://www.rfc-editor.org/info/rfc7518>\>.
:   

\[RFC7636\]
:   Sakimura, N., Ed., Bradley, J., and N. Agarwal, \"Proof Key for Code Exchange by OAuth Public Clients\", RFC 7636, DOI 10.17487/RFC7636, September 2015, \<<https://www.rfc-editor.org/info/rfc7636>\>.
:   

\[RFC7800\]
:   Jones, M., Bradley, J., and H. Tschofenig, \"Proof-of-Possession Key Semantics for JSON Web Tokens (JWTs)\", RFC 7800, DOI 10.17487/RFC7800, April 2016, \<<https://www.rfc-editor.org/info/rfc7800>\>.
:   

\[RFC8174\]
:   Leiba, B., \"Ambiguity of Uppercase vs Lowercase in RFC 2119 Key Words\", BCP 14, RFC 8174, DOI 10.17487/RFC8174, May 2017, \<<https://www.rfc-editor.org/info/rfc8174>\>.
:   

\[RFC8414\]
:   Jones, M., Sakimura, N., and J. Bradley, \"OAuth 2.0 Authorization Server Metadata\", RFC 8414, DOI 10.17487/RFC8414, June 2018, \<<https://www.rfc-editor.org/info/rfc8414>\>.
:   

\[RFC9101\]
:   Sakimura, N., Bradley, J., and M. Jones, \"The OAuth 2.0 Authorization Framework: JWT-Secured Authorization Request (JAR)\", RFC 9101, DOI 10.17487/RFC9101, August 2021, \<<https://www.rfc-editor.org/info/rfc9101>\>.
:   

\[RFC9126\]
:   Lodderstedt, T., Campbell, B., Sakimura, N., Tonge, D., and F. Skokan, \"OAuth 2.0 Pushed Authorization Requests\", RFC 9126, DOI 10.17487/RFC9126, September 2021, \<<https://www.rfc-editor.org/info/rfc9126>\>.
:   

\[RFC9207\]
:   Meyer zu Selhausen, K. and D. Fett, \"OAuth 2.0 Authorization Server Issuer Identification\", RFC 9207, DOI 10.17487/RFC9207, March 2022, \<<https://www.rfc-editor.org/info/rfc9207>\>.
:   

\[RFC9449\]
:   Fett, D., Campbell, B., Bradley, J., Lodderstedt, T., Jones, M., and D. Waite, \"OAuth 2.0 Demonstrating Proof of Possession (DPoP)\", RFC 9449, DOI 10.17487/RFC9449, September 2023, \<<https://www.rfc-editor.org/info/rfc9449>\>.
:   

\[RFC9901\]
:   Fett, D., Yasuda, K., and B. Campbell, \"Selective Disclosure for JSON Web Tokens\", RFC 9901, DOI 10.17487/RFC9901, November 2025, \<<https://www.rfc-editor.org/info/rfc9901>\>.
:   

## [13.](#section-13) [Informative References](#name-informative-references)

\[BSI.TR-02102-1\]
:   Federal Office for Information Security (BSI), \"Cryptographic Mechanisms: Recommendations and Key Lengths\", January 2025, \<<https://www.bsi.bund.de/SharedDocs/Downloads/EN/BSI/Publications/TechGuidelines/TG02102/BSI-TR-02102-1.pdf?__blob=publicationFile>\>.
:   

\[ECCG.ACM2\]
:   European Cybersecurity Certification Group, Sub-group on Cryptography, \"Agreed Cryptographic Mechanisms 2.0\", April 2025, \<<https://certification.enisa.europa.eu/document/download/a845662b-aee0-484e-9191-890c4cfa7aaa_en>\>.
:   

\[ETSI.TL\]
:   European Telecommunications Standards Institute (ETSI), \"ETSI TS 119 612 V2.4.1 Electronic Signatures and Trust Infrastructures (ESI); Trusted Lists\", August 2025, \<<https://www.etsi.org/deliver/etsi_ts/119600_119699/119612/02.04.01_60/ts_119612v020401p.pdf>\>.
:   

\[IANA.URI.Schemes\]
:   IANA, \"Uniform Resource Identifier (URI) Schemes\", \<<https://www.iana.org/assignments/uri-schemes>\>.
:   

\[NIST.SP.800-131A\]
:   Barker, E. and A. Roginsky, \"NIST SP 800-131A: Transitioning the Use of Cryptographic Algorithms and Key Lengths\", March 2019, \<<https://csrc.nist.gov/pubs/sp/800/131/a/r2/final>\>.
:   

\[NIST.SP.800-57\]
:   Barker, E., \"NIST SP 800-57 Part 1: Recommendation for Key Management: Part 1 -- General\", May 2020, \<<https://csrc.nist.gov/pubs/sp/800/57/pt1/r5/final>\>.
:   

\[eIDAS2.0\]
:   European Union, \"REGULATION (EU) 2024/1183 OF THE EUROPEAN PARLIAMENT AND OF THE COUNCIL of 11 April 2024 amending Regulation (EU) No 910/2014 as regards establishing the European Digital Identity Framework\", 2024, \<<https://eur-lex.europa.eu/legal-content/EN/TXT/HTML/?uri=OJ:L_202401183>\>.
:   

\[w3c.digital_credentials_api\]
:   Caceres, M., Cappalli, T., and M. A. Yosef, \"Digital Credentials API\", 8 December 2025, \<<https://www.w3.org/TR/2025/WD-digital-credentials-20251208/>\>.
:   

## [Appendix A.](#appendix-A) [IANA Considerations](#name-iana-considerations)

### [A.1.](#appendix-A.1) [Uniform Resource Identifier (URI) Schemes Registry](#name-uniform-resource-identifier)

This specification registers the following URI schemes in the IANA \"Uniform Resource Identifier (URI) Schemes\" registry \[[IANA.URI.Schemes](#IANA.URI.Schemes)\].[¶](#appendix-A.1-1)

#### [A.1.1.](#appendix-A.1.1) [haip-vci](#name-haip-vci)

-   Scheme name: haip-vci[¶](#appendix-A.1.1-1.1)
-   Status: Permanent[¶](#appendix-A.1.1-1.2)
-   Applications/protocols that use this scheme name: Wallets that implement the OIDF HAIP specification to offer a Credential using OpenID for Verifiable Credential Issuance[¶](#appendix-A.1.1-1.3)
-   Contact: OpenID Foundation Digital Credentials Protocols Working Group - openid-specs-digital-credentials-protocols@lists.openid.net[¶](#appendix-A.1.1-1.4)
-   Change Controller: OpenID Foundation Digital Credentials Protocols Working Group - openid-specs-digital-credentials-protocols@lists.openid.net[¶](#appendix-A.1.1-1.5)
-   Reference: [Section 4.2](#credential-offer) of this specification[¶](#appendix-A.1.1-1.6)

#### [A.1.2.](#appendix-A.1.2) [haip-vp](#name-haip-vp)

-   Scheme name: haip-vp[¶](#appendix-A.1.2-1.1)
-   Status: Permanent[¶](#appendix-A.1.2-1.2)
-   Applications/protocols that use this scheme name: Verifiers invoking Wallets that implement the OIDF HAIP specification to request the presentation of Credentials using OpenID for Verifiable Presentations[¶](#appendix-A.1.2-1.3)
-   Contact: OpenID Foundation Digital Credentials Protocols Working Group - openid-specs-digital-credentials-protocols@lists.openid.net[¶](#appendix-A.1.2-1.4)
-   Change Controller: OpenID Foundation Digital Credentials Protocols Working Group - openid-specs-digital-credentials-protocols@lists.openid.net[¶](#appendix-A.1.2-1.5)
-   Reference: [Section 5.1](#oid4vp-redirects) of this specification[¶](#appendix-A.1.2-1.6)

## [Appendix B.](#appendix-B) [Acknowledgements](#name-acknowledgements)

We would like to thank Patrick Amrein, Paul Bastian, Brian Campbell, Lee Campbell, Tim Cappalli, Stefan Charsley, Gabe Cohen, Andrii Deinega, Rajvardhan Deshmukh, Daniel Fett, Pedro Felix, Ryan Galluzzo, Timo Glastra, Martijn Haring, Bjorn Hjelm, Alen Horvat, Łukasz Jaromin, Mike Jones, Markus Kreusch, Philipp Lehwalder, Tobias Looker, Hicham Lozi, Mirko Mollik, Andres Olave, Gareth Oliver, Oliver Terbu, Giuseppe De Marco, Mikel Pintor, Joel Posti, Dima Postnikov, Andreea Prian, Bob Reynders, Samuel Rinnetmäki, Peter Sorotokin, Jan Vereecken, Jin Wen, Hakan Yildiz and David Zeuthen for their valuable feedback and contributions to this specification.[¶](#appendix-B-1)

## [Appendix C.](#appendix-C) [Notices](#name-notices)

Copyright (c) 2025 The OpenID Foundation.[¶](#appendix-C-1)

The OpenID Foundation (OIDF) grants to any Contributor, developer, implementer, or other interested party a non-exclusive, royalty free, worldwide copyright license to reproduce, prepare derivative works from, distribute, perform and display, this Implementers Draft, Final Specification, or Final Specification Incorporating Errata Corrections solely for the purposes of (i) developing specifications, and (ii) implementing Implementers Drafts, Final Specifications, and Final Specification Incorporating Errata Corrections based on such documents, provided that attribution be made to the OIDF as the source of the material, but that such attribution does not indicate an endorsement by the OIDF.[¶](#appendix-C-2)

The technology described in this specification was made available from contributions from various sources, including members of the OpenID Foundation and others. Although the OpenID Foundation has taken steps to help ensure that the technology is available for distribution, it takes no position regarding the validity or scope of any intellectual property or other rights that might be claimed to pertain to the implementation or use of the technology described in this specification or the extent to which any license under such rights might or might not be available; neither does it represent that it has made any independent effort to identify any such rights. The OpenID Foundation and the contributors to this specification make no (and hereby expressly disclaim any) warranties (express, implied, or otherwise), including implied warranties of merchantability, non-infringement, fitness for a particular purpose, or title, related to this specification, and the entire risk as to implementing this specification is assumed by the implementer. The OpenID Intellectual Property Rights policy (found at openid.net) requires contributors to offer a patent promise not to assert certain patent claims against other contributors and against implementers. OpenID invites any interested party to bring to its attention any copyrights, patents, patent applications, or other proprietary rights that may cover technology that may be required to practice this specification.[¶](#appendix-C-3)

## [Authors\' Addresses](#name-authors-addresses)

Kristina Yasuda

SPRIND

Email: <kristina.yasuda@sprind.org>

Torsten Lodderstedt

SPRIND

Email: <torsten@lodderstedt.net>

Christian Bormann

SPRIND

Email: <chris.bormann@gmx.de>

Joseph Heenan

Authlete

Email: <joseph@heenan.me.uk>
