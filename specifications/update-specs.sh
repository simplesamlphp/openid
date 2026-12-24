#!/usr/bin/env bash

# Update the specifications

# Check if pandoc is installed
if ! command -v pandoc &> /dev/null
then
    echo "pandoc could not be found. Please install it to run this script."
    exit 1
fi

URLS=(
    # OpenID specifications
    "https://openid.net/specs/openid-4-verifiable-credential-issuance-1_0.html"
    "https://openid.net/specs/openid-federation-1_0.html"
    "https://openid.net/specs/openid-federation-entity-collection-1_0.html"
    "https://openid.net/specs/openid-connect-core-1_0.html"
    "https://openid.net/specs/openid-connect-discovery-1_0.html"
    "https://openid.net/specs/openid-connect-registration-1_0.html"
    "https://openid.net/specs/openid-connect-rpinitiated-1_0.html"
    "https://openid.net/specs/openid-connect-frontchannel-1_0.html"
    "https://openid.net/specs/openid-connect-backchannel-1_0.html"
    "https://openid.net/specs/openid-connect-4-identity-assurance-1_0.html"
    "https://openid.net/specs/openid4vc-high-assurance-interoperability-profile-1_0.html"
    # W3C specifications
    "https://www.w3.org/TR/vc-data-model-2.0/"
    "https://www.w3.org/TR/vc-jose-cose/"
    "https://www.w3.org/TR/vc-imp-guide/"
    "https://www.w3.org/TR/did-1.0/"
    "https://www.w3.org/TR/vc-data-integrity/"
    "https://www.w3.org/TR/json-ld11/"
    # DIIP specifications
    "https://fidescommunity.github.io/DIIP/"
    # OAuth 2.0 specifications
    "https://www.rfc-editor.org/rfc/rfc6749.html" # RFC 6749 OAuth 2.0 Authorization Framework
    "https://www.rfc-editor.org/rfc/rfc9126.html" # RFC 9126 OAuth 2.0 Pushed Authorization Requests
    "https://www.rfc-editor.org/rfc/rfc9101.html" # RFC 9101 The OAuth 2.0 Authorization Framework: JWT-Secured Authorization Request (JAR)
    "https://www.rfc-editor.org/rfc/rfc9068.html" # RFC 9068 JSON Web Token (JWT) Profile for OAuth 2.0 Access Tokens
    "https://openid.net/specs/oauth-v2-multiple-response-types-1_0.html" # OAuth 2.0 Multiple Response Type Encoding Practices
    "https://openid.net/specs/oauth-v2-form-post-response-mode-1_0.html" # OAuth 2.0 Form Post Response Mode
    # CBOR and COSE specifications
    "https://www.rfc-editor.org/rfc/rfc8610.html" # RFC 8610 Concise Data Definition Language (CDDL)
    "https://www.rfc-editor.org/rfc/rfc8943.html" # RFC 8943 CBOR Tags for Date
    "https://www.rfc-editor.org/rfc/rfc8949.html" # RFC 8949 Concise Binary Object Representation (CBOR)
    "https://www.rfc-editor.org/rfc/rfc9052.html" # RFC 9052 COSE: Structures and Process
    "https://www.rfc-editor.org/rfc/rfc9053.html" # RFC 9053 COSE: Initial Algorithms
    "https://www.rfc-editor.org/rfc/rfc9360.html" # RFC 9360 COSE: Header Parameters for Carrying and Referencing X.509 Certificates
    "https://www.rfc-editor.org/rfc/rfc9864.html" # RFC 9864 Fully-Specified Algorithms for JOSE and COSE
    # IETF specifications
    "https://drafts.oauth.net/draft-ietf-oauth-status-list/draft-ietf-oauth-status-list.html" # Token Status List (TSL) (DRAFT)
)

# For each of the specifications, fetch the content from the URL and save it
# to a local markdown file. Use `pandoc` to convert the HTML to markdown.
# The output file should be named after the last part of the URL, without the
# extension. For example, for the URL "https://example.com/specs/spec1.html",
# the output file should be "spec1.md".
# The output file should be saved in the "specifications" directory.

SPEC_DIR="$(dirname "$0")"

for URL in "${URLS[@]}"
do
    # Extract the filename without extension
    FILENAME=$(basename "$URL" .html)
    OUTPUT_FILE="$SPEC_DIR/$FILENAME.md"

    echo "Updating $FILENAME..."

    # Fetch and convert
    # -f html: from HTML
    # -t markdown: to Markdown, with additional extensions to clean up the output
    # -s: standalone
    # --wrap=none: optional, to avoid unnecessary line breaks if preferred
    
    PANDOC_FORMAT="markdown-fenced_divs-bracketed_spans-header_attributes-link_attributes-inline_code_attributes-raw_html-native_divs-native_spans"

    if curl -s "$URL" | pandoc -f html -t "$PANDOC_FORMAT" -s --wrap=none -o "$OUTPUT_FILE"; then
        echo "Successfully updated $OUTPUT_FILE"
    else
        echo "Failed to update $FILENAME"
    fi
done


