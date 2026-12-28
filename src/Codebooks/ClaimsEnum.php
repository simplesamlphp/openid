<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\Codebooks;

enum ClaimsEnum: string
{
    // _SelectiveDisclosure
    case _Sd = '_sd';

    // _SelectiveDisclosureAlgorithm
    case _SdAlg = '_sd_alg';

    // Trust Chain constraint, OpenID Federation 1.0 section 6.2
    case AllowedEntityTypes = 'allowed_entity_types';

    // @context
    case AtContext = '@context';

    case AtDirection = '@direction';

    case AtLanguage = '@language';

    // @type
    case AtType = '@type';

    case AtValue = '@value';

    // Authentication Context Class Reference
    case Acr = 'acr';

    case AcrValuesSupported = 'acr_values_supported';

    // Algorithm
    case Alg = 'alg';

    // AlgorithmValuesSupported
    case AlgValuesSupported = 'alg_values_supported';

    // AlternativeText
    case AltText = 'alt_text';

    // Status List Aggregation URI
    case AggregationUri = 'aggregation_uri';

    // Authentication Methods References
    case Amr = 'amr';

    case ApplicationType = 'application_type';

    // Access Token hash
    case ATHash = 'at_hash';

    // Access token hash of a DPoP proof, RFC 9449 section 4.2
    case Ath = 'ath';

    // Keys a key attestation attests, OpenID4VCI 1.0 Appendix D.1
    case AttestedKeys = 'attested_keys';

    // Audience
    case Aud = 'aud';

    case AuthTime = 'auth_time';

    case AuthorityHints = 'authority_hints';

    case AuthorizationEndpoint = 'authorization_endpoint';

    case AuthorizationResponseIssParameterSupported = 'authorization_response_iss_parameter_supported';

    case AuthorizationServer = 'authorization_server';

    case AuthorizationServers = 'authorization_servers';

    // Authorized party
    case Azp = 'azp';

    // JWS unencoded payload option, RFC 7797 section 3.
    case B64 = 'b64';

    case BackChannelLogoutSessionRequired = 'backchannel_logout_session_required';

    case BackChannelLogoutSessionSupported = 'backchannel_logout_session_supported';

    case BackChannelLogoutSupported = 'backchannel_logout_supported';

    case BackChannelLogoutUri = 'backchannel_logout_uri';

    case BatchCredentialIssuance = 'batch_credential_issuance';

    case BackgroundColor = 'background_color';

    case BackgroundImage = 'background_image';

    case BatchSize = 'batch_size';

    // Number of bits per Referenced Token in a Status List
    case Bits = 'bits';

    // Code hash
    case CHash = 'c_hash';

    // Certification of a key storage component, OpenID4VCI 1.0 Appendix D.1
    case Certification = 'certification';

    // Client Attestation PoP challenge, draft-ietf-oauth-attestation-based-client-auth-07 section 5.2
    case Challenge = 'challenge';

    case ClaimTypesSupported = 'claim_types_supported';

    case Claims = 'claims';

    case ClaimsLocalesSupported = 'claims_locales_supported';

    case ClaimsSupported = 'claims_supported';

    case ClaimsParameterSupported = 'claims_parameter_supported';

    // Authorization Server metadata, draft-ietf-oauth-attestation-based-client-auth-07 section 10.1
    case ClientAttestationPopSigningAlgValuesSupported = 'client_attestation_pop_signing_alg_values_supported';

    // Authorization Server metadata, draft-ietf-oauth-attestation-based-client-auth-07 section 10.1
    case ClientAttestationSigningAlgValuesSupported = 'client_attestation_signing_alg_values_supported';

    case ClientId = 'client_id';

    case ClientIdIssuedAt = 'client_id_issued_at';

    case ClientName = 'client_name';

    case ClientRegistrationTypes = 'client_registration_types';

    case ClientRegistrationTypesSupported = 'client_registration_types_supported';

    case ClientSecret = 'client_secret';

    case ClientSecretExpiresAt = 'client_secret_expires_at';

    case ClientUri = 'client_uri';

    // Confirmation
    case Cnf = 'cnf';

    case CodeChallengeMethodsSupported = 'code_challenge_methods_supported';

    // Trust Chain constraints of a Subordinate Statement, OpenID Federation 1.0 section 6.2
    case Constraints = 'constraints';

    case Contacts = 'contacts';

    case Controller = 'controller';

    case CredentialConfigurationId = 'credential_configuration_id';

    case CredentialConfigurationIds = 'credential_configuration_ids';

    case CredentialConfigurationsSupported = 'credential_configurations_supported';

    case CredentialDefinition = 'credential_definition';

    case CredentialEndpoint = 'credential_endpoint';

    case CredentialIdentifier = 'credential_identifier';

    case CredentialIdentifiers = 'credential_identifiers';

    case CredentialIssuer = 'credential_issuer';

    case CredentialMetadata = 'credential_metadata';

    case CredentialResponseEncryption = 'credential_response_encryption';

    case Credential_Schema = 'credentialSchema';

    // CredentialSigningAlgorithmValuesSupported
    case CredentialSigningAlgValuesSupported = 'credential_signing_alg_values_supported';

    case Credential_Status = 'credentialStatus';

    case Credential_Subject = 'credentialSubject';

    // Critical (JOSE header parameter, RFC 7515; claim, OpenID Federation 1.0 section 13.4).
    case Crit = 'crit';

    case CryptographicBindingMethodsSupported = 'cryptographic_binding_methods_supported';

    case CryptographicSuitesSupported = 'cryptographic_suites_supported';

    case DefaultAcrValues = 'default_acr_values';

    case DefaultMaxAge = 'default_max_age';

    case DeferredCredentialEndpoint = 'deferred_credential_endpoint';

    case Delegation = 'delegation';

    case Description = 'description';

    case Display = 'display';

    case DisplayName = 'display_name';

    case DisplayValuesSupported = 'display_values_supported';

    // Credential Issuer metadata, OpenID4VCI 1.0 Appendix A.2.2
    case Doctype = 'doctype';

    case DotDotDot = '...';

    // Client metadata, RFC 9449 section 5.2
    case DpopBoundAccessTokens = 'dpop_bound_access_tokens';

    // Authorization request parameter, RFC 9449 section 10
    case DpopJkt = 'dpop_jkt';

    // Authorization server metadata, RFC 9449 section 5.1
    case DpopSigningAlgValuesSupported = 'dpop_signing_alg_values_supported';

    case EndSessionEndpoint = 'end_session_endpoint';

    case EncryptionRequired = 'encryption_required';

    // EncryptionValuesSupported
    case EncValuesSupported = 'enc_values_supported';

    case Events = 'events';

    case Evidence = 'evidence';

    // Member of naming_constraints
    case Excluded = 'excluded';

    // ExpirationTime
    case Exp = 'exp';

    case Expiration_Date = 'expirationDate';

    case Entities = 'entities';

    case EntityId = 'entity_id';

    case EntityTypes = 'entity_types';

    // RFC 7643 User attribute, registered as a JWT claim by RFC 9068 section 7.2.1.3.
    case Entitlements = 'entitlements';

    // The Issuer's OpenID Federation Entity Identifier, carried by an SD-JWT VC under OpenID Fed DCP
    // (DIIP v5, Appendix B).
    case Fed = 'fed';

    case FederationCollectionEndpoint = 'federation_collection_endpoint';

    case FederationFetchEndpoint = 'federation_fetch_endpoint';

    case FederationListEndpoint = 'federation_list_endpoint';

    case FederationTrustMarkEndpoint = 'federation_trust_mark_endpoint';

    case FederationTrustMarkStatusEndpoint = 'federation_trust_mark_status_endpoint';

    case Format = 'format';

    case Grants = 'grants';

    case GrantTypes = 'grant_types';

    case GrantTypesSupported = 'grant_types_supported';

    // RFC 7643 User attribute, registered as a JWT claim by RFC 9068 section 7.2.1.2.
    case Groups = 'groups';

    case HomepageUri = 'homepage_uri';

    // HTTP method of a DPoP proof, RFC 9449 section 4.2
    case Htm = 'htm';

    // HTTP target URI of a DPoP proof, RFC 9449 section 4.2
    case Htu = 'htu';

    // IssuedAt
    case Iat = 'iat';

    // Identifier
    case Id = 'id';

    // Index of a Referenced Token in a Status List
    case Idx = 'idx';

    case InputMode = 'input_mode';

    case IdTokenEncryptionAlgValuesSupported = 'id_token_encryption_alg_values_supported';

    case IdTokenEncryptionEncValuesSupported = 'id_token_encryption_enc_values_supported';

    case IdTokenEncryptedResponseAlg = 'id_token_encrypted_response_alg';

    case IdTokenEncryptedResponseEnc = 'id_token_encrypted_response_enc';

    case IdTokenSignedResponseAlg = 'id_token_signed_response_alg';

    case IdTokenSigningAlgValuesSupported = 'id_token_signing_alg_values_supported';

    case InformationUri = 'information_uri';

    case InitiateLoginUri = 'initiate_login_uri';

    case IntrospectionEndpoint = 'introspection_endpoint';

    case IntrospectionEndpointAuthMethodsSupported = 'introspection_endpoint_auth_methods_supported';

    case IntrospectionEndpointAuthSigningAlgValuesSupported =
    'introspection_endpoint_auth_signing_alg_values_supported';

    // Issuer
    case Iss = 'iss';

    case Issuance_Date = 'issuanceDate';

    case Issuer = 'issuer';

    case IssuerState = 'issuer_state';

    // JWK SHA-256 Thumbprint confirmation method, RFC 9449 section 6.1
    case Jkt = 'jkt';

    // JWT ID
    case Jti = 'jti';

    // JsonWebKey
    case Jwk = 'jwk';

    // JsonWebKeySet
    case Jwks = 'jwks';

    case JwksUri = 'jwks_uri';

    case Keywords = 'keywords';

    // KeyId
    case Kid = 'kid';

    // JOSE header of a jwt proof carrying a key attestation, OpenID4VCI 1.0 Appendix F.1
    case KeyAttestation = 'key_attestation';

    case KeyAttestationsRequired = 'key_attestations_required';

    case KeyStorage = 'key_storage';

    case Keys = 'keys';

    case LastUpdated = 'last_updated';

    case Length = 'length';

    case Locale = 'locale';

    case Logo = 'logo';

    case LogoUri = 'logo_uri';

    // Base64url-encoded compressed byte array of a Status List
    case Lst = 'lst';

    case Mandatory = 'mandatory';

    // Trust Chain constraint
    case MaxPathLength = 'max_path_length';

    case Metadata = 'metadata';

    case MetadataPolicy = 'metadata_policy';

    // MetadataPolicyCritical
    case MetadataPolicyCrit = 'metadata_policy_crit';

    case Name = 'name';

    // Trust Chain constraint
    case NamingConstraints = 'naming_constraints';

    case Next = 'next';

    case Nonce = 'nonce';

    case NonceEndpoint = 'nonce_endpoint';

    // NonceValue
    case NonceVal = 'nonce_val';

    // NotBefore
    case Nbf = 'nbf';

    case Notification = 'notification';

    case NotificationEndpoint = 'notification_endpoint';

    // OpenIDProviderPolicyUri
    case OpPolicyUri = 'op_policy_uri';

    // OpenIDProviderTermsOfServiceUri
    case OpTosUri = 'op_tos_uri';

    case OrganizationName = 'organization_name';

    case OrganizationUri = 'organization_uri';

    case Path = 'path';

    case PeerTrustChain = 'peer_trust_chain';

    // Member of naming_constraints
    case Permitted = 'permitted';

    // Of a W3C VCDM `termsOfUse` entry; under OpenID Fed DCP it carries the Issuer's Entity Identifier.
    case Policy_Id = 'policyId';

    case PolicyUri = 'policy_uri';

    case PostLogoutRedirectUris = 'post_logout_redirect_uris';

    case PreAuthorizedCode = 'pre-authorized_code';

    case PreAuthorizedGrantAnonymousAccessSupported = 'pre-authorized_grant_anonymous_access_supported';

    case Proof = 'proof';

    case Proofs = 'proofs';

    // ProofSigningAlgorithmValuesSupported
    case ProofSigningAlgValuesSupported = 'proof_signing_alg_values_supported';

    case ProofTypesSupported = 'proof_types_supported';

    case PublicKeyJwk = 'publicKeyJwk';

    case PublicKeyMultibase = 'publicKeyMultibase';

    case PushedAuthorizationRequestEndpoint = 'pushed_authorization_request_endpoint';

    case RedirectUris = 'redirect_uris';

    // Reference
    case Ref = 'ref';

    case Refresh_Service = 'refreshService';

    case RegistrationAccessToken = 'registration_access_token';

    case RegistrationClientUri = 'registration_client_uri';

    case RegistrationEndpoint = 'registration_endpoint';

    case RequestAuthenticationMethodsSupported = 'request_authentication_methods_supported';

    case RequestAuthenticationSigningAlgValuesSupported = 'request_authentication_signing_alg_values_supported';

    case RequestObjectEncryptionAlg = 'request_object_encryption_alg';

    case RequestObjectEncryptionAlgValuesSupported = 'request_object_encryption_alg_values_supported';

    case RequestObjectEncryptionEnc = 'request_object_encryption_enc';

    case RequestObjectEncryptionEncValuesSupported = 'request_object_encryption_enc_values_supported';

    case RequestObjectSigningAlg = 'request_object_signing_alg';

    case RequestObjectSigningAlgValuesSupported = 'request_object_signing_alg_values_supported';

    case RequestParameterSupported = 'request_parameter_supported';

    case RequestUriParameterSupported = 'request_uri_parameter_supported';

    case RequestUris = 'request_uris';

    case RequireAuthTime = 'require_auth_time';

    case RequirePushedAuthorizationRequests = 'require_pushed_authorization_requests';

    case RequireRequestUriRegistration = 'require_request_uri_registration';

    case RequireSignedRequestObject = 'require_signed_request_object';

    case ResponseModesSupported = 'response_modes_supported';

    case ResponseTypes = 'response_types';

    case ResponseTypesSupported = 'response_types_supported';

    case RevocationEndpoint = 'revocation_endpoint';

    case RevocationEndpointAuthMethodsSupported = 'revocation_endpoint_auth_methods_supported';

    case RevocationEndpointAuthSigningAlgValuesSupported = 'revocation_endpoint_auth_signing_alg_values_supported';

    // RFC 7643 User attribute, registered as a JWT claim by RFC 9068 section 7.2.1.1.
    case Roles = 'roles';

    case Scope = 'scope';

    case ScopesSupported = 'scopes_supported';

    case SectorIdentifierUri = 'sector_identifier_uri';

    case ServiceDocumentation = 'service_documentation';

    // Session ID
    case Sid = 'sid';

    case SignedJwksUri = 'signed_jwks_uri';

    case SignedMetadata = 'signed_metadata';

    case SoftwareId = 'software_id';

    case SoftwareStatement = 'software_statement';

    case SoftwareVersion = 'software_version';

    case Status = 'status';

    // Token Status List. Note: not to be confused with Credential_Status ('credentialStatus'), which is W3C VCDM.
    case StatusList = 'status_list';

    // Subject
    case Sub = 'sub';

    // Subject JWK
    case SubJwk = 'sub_jwk';

    case SubjectType = 'subject_type';

    case SubjectTypesSupported = 'subject_types_supported';

    case Terms_Of_Use = 'termsOfUse';

    case TextColor = 'text_color';

    case TokenEndpoint = 'token_endpoint';

    case TokenEndpointAuthMethod = 'token_endpoint_auth_method';

    case TokenEndpointAuthMethodsSupported = 'token_endpoint_auth_methods_supported';

    case TokenEndpointAuthSigningAlg = 'token_endpoint_auth_signing_alg';

    case TokenEndpointAuthSigningAlgValuesSupported = 'token_endpoint_auth_signing_alg_values_supported';

    case TosUri = 'tos_uri';

    // Time To Live
    case Ttl = 'ttl';

    // Type
    case Typ = 'typ';

    case Type = 'type';

    case TrustAnchorHints = 'trust_anchor_hints';

    case TrustChain = 'trust_chain';

    case TrustMark = 'trust_mark';

    case TrustMarkIssuers = 'trust_mark_issuers';

    case TrustMarkOwners = 'trust_mark_owners';

    case TrustMarkType = 'trust_mark_type';

    case TrustMarks = 'trust_marks';

    // TransactionCode
    case TxCode = 'tx_code';

    // UI Infos
    case UiInfos = 'ui_infos';

    // UserInterfaceLocalesSupported
    case UiLocalesSupported = 'ui_locales_supported';

    case Uri = 'uri';

    case Use = 'use';

    case UserAuthentication = 'user_authentication';

    case UserinfoEndpoint = 'userinfo_endpoint';

    case UserinfoEncryptedResponseAlg = 'userinfo_encrypted_response_alg';

    case UserinfoEncryptedResponseEnc = 'userinfo_encrypted_response_enc';

    case UserinfoEncryptionAlgValuesSupported = 'userinfo_encryption_alg_values_supported';

    case UserinfoEncryptionEncValuesSupported = 'userinfo_encryption_enc_values_supported';

    case UserinfoSignedResponseAlg = 'userinfo_signed_response_alg';

    case UserinfoSigningAlgValuesSupported = 'userinfo_signing_alg_values_supported';

    case ValidFrom = 'validFrom';

    case ValidUntil = 'validUntil';

    // VerifiableCredential
    case Vc = 'vc';

    // VerifiableCredentialType
    case Vct = 'vct';

    case VctIntegrity = 'vct#integrity';

    case VerificationMethod = 'verificationMethod';

    // X509certificateChain
    case X5c = 'x5c';
}
