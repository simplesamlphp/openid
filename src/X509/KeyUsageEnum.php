<?php

declare(strict_types=1);

namespace SimpleSAML\OpenID\X509;

/**
 * The bits of the key usage extension, by the names RFC 5280 section 4.2.1.3 gives them.
 */
enum KeyUsageEnum: string
{
    case DigitalSignature = 'digitalSignature';

    case NonRepudiation = 'nonRepudiation';

    case KeyEncipherment = 'keyEncipherment';

    case DataEncipherment = 'dataEncipherment';

    case KeyAgreement = 'keyAgreement';

    case KeyCertSign = 'keyCertSign';

    case CrlSign = 'cRLSign';

    case EncipherOnly = 'encipherOnly';

    case DecipherOnly = 'decipherOnly';
}
