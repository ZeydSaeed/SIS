<?php

namespace App\Application\Results\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Results\Results\SaveResultsPageSettingsResult;
use App\Application\Results\Support\ResultsPageSettingsWriter;

final class SaveResultsPageSettingsHandler implements CommandHandler
{
    public const COMMAND_NAME = 'Results.SaveResultsPageSettings';

    public function __construct(private readonly ResultsPageSettingsWriter $writer) {}

    public function handle(Command $command): SaveResultsPageSettingsResult
    {
        assert($command instanceof SaveResultsPageSettingsCommand);
        $out = $this->writer->save($command, self::COMMAND_NAME);

        return new SaveResultsPageSettingsResult(true, $out['version'], fromIdempotencyCache: $out['replayed']);
    }
}
