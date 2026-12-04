<?php

namespace App\Application\Grading\Support;

use App\Application\Grading\Commands\SaveGradingItemTypeCommand;
use App\Application\Grading\Contracts\GradingItemTypeStorePort;
use App\Domain\Grading\Exceptions\GradingException;

/** «أنواع المكوّن / التقويم»: the school's own types, and its overrides of the built-in ones (renamed or hidden). */
final class GradingItemTypeService
{
    /** Built-in codes a school may rename or hide (component 1–13, evaluation 1–5). */
    private const BUILT_IN = [1 => [1, 13], 2 => [1, 5]];

    public function __construct(private readonly GradingItemTypeStorePort $types) {}

    /** @return array<string, mixed> */
    public function save(SaveGradingItemTypeCommand $command): array
    {
        return $command->builtInCode !== null ? $this->builtIn($command) : $this->own($command);
    }

    /** @return array<string, mixed> */
    private function own(SaveGradingItemTypeCommand $command): array
    {
        if (! isset(self::BUILT_IN[$command->category])) {
            throw GradingException::invalidInput();
        }
        if ($command->typeId !== null) {
            $type = $this->types->find($command->schoolId, $command->typeId);
            if ($type === null || $type['category'] !== $command->category || $type['code'] < 100) {
                throw GradingException::notFound();
            }
            if ($command->archive) {
                $this->types->archive($command->schoolId, $command->typeId, $command->actorUserId);

                return ['type_id' => $command->typeId, 'archived' => true];
            }
        }
        $name = $this->name($command);
        if ($command->typeId !== null) {
            // Saving an archived type brings it back (status «فعّال»).
            $this->types->restore($command->schoolId, $command->typeId, $name, $command->actorUserId);

            return ['type_id' => $command->typeId];
        }
        $code = $command->code ?? $this->types->nextCode($command->schoolId, $command->category);
        if ($code < 100 || $code > 32767 || $this->types->findCode($command->schoolId, $command->category, $code) !== null) {
            throw GradingException::typeCodeTaken();
        }

        return ['type_id' => $this->types->insert($command->schoolId, $command->category, $code, $name, $command->actorUserId), 'code' => $code];
    }

    /**
     * A built-in type: the school's override row holds its new name, or hides it (archived). Items keep their code.
     *
     * @return array<string, mixed>
     */
    private function builtIn(SaveGradingItemTypeCommand $command): array
    {
        [$min, $max] = self::BUILT_IN[$command->category] ?? throw GradingException::invalidInput();
        $code = (int) $command->builtInCode;
        if ($code < $min || $code > $max) {
            throw GradingException::invalidInput();
        }
        $row = $this->types->findCode($command->schoolId, $command->category, $code);
        if ($command->archive) {
            if ($row === null) {
                return ['type_id' => $this->types->insertWithStatus($command->schoolId, $command->category, $code, 'built-in '.$code, 2, $command->actorUserId), 'archived' => true];
            }
            $this->types->archive($command->schoolId, $row['id'], $command->actorUserId);

            return ['type_id' => $row['id'], 'archived' => true];
        }
        $name = $this->name($command, $row['id'] ?? null);
        if ($row === null) {
            return ['type_id' => $this->types->insertWithStatus($command->schoolId, $command->category, $code, $name, 1, $command->actorUserId)];
        }
        $this->types->restore($command->schoolId, $row['id'], $name, $command->actorUserId);

        return ['type_id' => $row['id']];
    }

    private function name(SaveGradingItemTypeCommand $command, ?int $exceptId = null): string
    {
        $name = trim($command->name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw GradingException::invalidInput();
        }
        if ($this->types->nameTaken($command->schoolId, $command->category, $name, $exceptId ?? $command->typeId)) {
            throw GradingException::typeNameTaken();
        }

        return $name;
    }
}
