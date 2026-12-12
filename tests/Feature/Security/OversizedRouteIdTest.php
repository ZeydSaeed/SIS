<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * QA-D-006: an id with more digits than an int holds passes `whereNumber` but cannot be bound to an `int` action
 * parameter (TypeError → 500). It names no record, so the answer is 404 — and nothing internal is disclosed.
 */
final class OversizedRouteIdTest extends TestCase
{
    #[Test]
    public function an_id_beyond_the_int_range_is_not_found_not_a_server_error(): void
    {
        Route::get('/__qa/oversized/{id}', static fn (int $id): string => 'id '.$id)->whereNumber('id');

        $this->get('/__qa/oversized/42')->assertOk()->assertSee('id 42');
        $this->get('/__qa/oversized/999999999999999999999')->assertNotFound();
    }

    #[Test]
    public function other_type_errors_are_not_hidden(): void
    {
        Route::get('/__qa/broken', static function (): string {
            return (static fn (int $n): string => (string) $n)('not a number');
        });

        $this->get('/__qa/broken')->assertServerError();
    }
}
