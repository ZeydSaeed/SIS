<?php

namespace App\Domain\Results\Exceptions;

use App\Domain\Shared\Exceptions\SisDomainException;

/** «النتائج» page settings refusals (results.settings.*), localized by the pages. */
final class ResultsPageSettingsException extends SisDomainException
{
    public static function unknownPage(): self
    {
        return new self('Unknown results settings page.', 'results.settings.page_invalid');
    }

    public static function invalid(): self
    {
        return new self('The settings are not valid.', 'results.settings.invalid');
    }

    public static function stale(): self
    {
        return new self('Someone else saved these settings; reload the page and try again.', 'results.settings.stale');
    }

    public static function forbidden(): self
    {
        return new self('You may not change the results settings.', 'results.settings.forbidden');
    }

    public static function keyRequired(): self
    {
        return new self('An idempotency key is required.', 'results.settings.idempotency_key_required');
    }
}
