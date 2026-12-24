<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())
  // Ignore suggested optional dependencies
  ->ignoreErrorsOnExtension('ext-curl', [ErrorType::SHADOW_DEPENDENCY])
  ->ignoreErrorsOnExtension('ext-sodium', [ErrorType::SHADOW_DEPENDENCY])
  // spomky-labs/pki-framework needs it to compare certificate names without ext-intl, but does not require it
  ->ignoreErrorsOnPackage('symfony/polyfill-intl-normalizer', [ErrorType::UNUSED_DEPENDENCY]);

