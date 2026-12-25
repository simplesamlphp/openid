<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\X509;

/**
 * One attribute of a distinguished name, such as the common name.
 */
class NameAttribute
{
    public const OID_COMMON_NAME = '2.5.4.3';

    public const OID_COUNTRY = '2.5.4.6';

    public const OID_STATE_OR_PROVINCE = '2.5.4.8';

    public const OID_ORGANIZATION = '2.5.4.10';


    /**
     * @param string $oid The attribute type.
     * @param ?string $text The value in UTF-8; null when it is not text Asn1Text reads, such as a TeletexString.
     * @param ?int $stringType The type of the string the value is, by its ASN.1 tag: 12 for a UTF8String, 19 for a
     * PrintableString. Null when the value is not one in DER, such as a string in parts.
     */
    public function __construct(
        public readonly string $oid,
        public readonly ?string $text,
        public readonly ?int $stringType,
    ) {
    }
}
