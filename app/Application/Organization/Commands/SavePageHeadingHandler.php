<?php

namespace App\Application\Organization\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Organization\Contracts\PageHeadingAuthorityPort;
use App\Application\Organization\Contracts\PageHeadingStorePort;
use App\Application\Organization\Results\SavePageHeadingResult;
use App\Application\Organization\Support\PageHeadingTemplate;
use App\Application\Organization\Support\RoomCatalogueTransaction;
use InvalidArgumentException;

/**
 * «ترويسة الصفحات»: checks the editor's permission (server side, whatever the page showed), cleans the template to its
 * rules and replaces the school's heading in one transaction (idempotent; outbox event staged inside it).
 */
final class SavePageHeadingHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SavePageHeading';

    public function __construct(
        private readonly RoomCatalogueTransaction $tx,
        private readonly PageHeadingStorePort $store,
        private readonly PageHeadingAuthorityPort $authority,
    ) {}

    public function handle(Command $command): SavePageHeadingResult
    {
        assert($command instanceof SavePageHeadingCommand);
        if (! $this->authority->canEdit($command->actorUserId, $command->schoolId)) {
            return SavePageHeadingResult::failure('page_heading.forbidden');
        }
        $replayed = $this->tx->replayed($command->idempotencyKey, self::COMMAND_NAME);
        if ($replayed !== null) {
            return SavePageHeadingResult::fromIdempotency($replayed);
        }
        try {
            $template = PageHeadingTemplate::normalize($command->template);
        } catch (InvalidArgumentException) {
            return SavePageHeadingResult::failure('page_heading.invalid');
        }

        return $this->tx->run(
            SavePageHeadingResult::class,
            $command->idempotencyKey,
            self::COMMAND_NAME,
            'page_heading',
            $command->schoolId,
            'heading',
            fn (): int => $this->store->put($command->schoolId, $template, $command->actorUserId),
        );
    }
}
