<?php

namespace App\Actions\People;

use App\Enums\LogAction;
use App\Models\Person;
use App\Services\ActivityLogger;
use App\Support\BanglaText;
use App\Support\PhoneNumber;
use App\Support\Typed;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * What saving a customer and saving a supplier have in common.
 */
trait SavesPerson
{
    public function __construct(private ActivityLogger $logger) {}

    private function text(mixed $value): ?string
    {
        return Str::squish(BanglaText::normalize(Typed::text($value))) ?: null;
    }

    private function phone(mixed $value): ?string
    {
        $typed = Typed::text($value);
        $phone = PhoneNumber::normalize($typed);

        // Something typed without any digit is still wrong, not empty.
        return $typed === '' ? null : ($phone === '' ? $typed : $phone);
    }

    /**
     * Save the values and log only what changed.
     *
     * @template T of Person
     *
     * @param  T  $person
     * @param  array<string, mixed>  $data
     * @return T
     */
    private function store(Person $person, array $data): Person
    {
        $isNew = ! $person->exists;
        $before = $person->attributesToArray();
        $person->fill($data);
        $changed = array_keys(Arr::only($person->getDirty(), array_keys($data)));

        if ($changed === []) {
            return $person;
        }

        $person->save();
        $this->logger->record(
            $isNew ? LogAction::Created : LogAction::Updated,
            $person,
            $isNew ? 'log.person.created' : 'log.person.updated',
            ['name' => $person->name],
            $isNew ? [] : Arr::only($before, $changed),
            array_filter(Arr::only($person->attributesToArray(), $changed), fn (mixed $value): bool => ! $isNew || $value !== null),
        );

        return $person;
    }
}
