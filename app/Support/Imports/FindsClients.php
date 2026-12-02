<?php

namespace App\Support\Imports;

use App\Models\Client;
use Illuminate\Support\Str;

/**
 * Finds the client a row is about: by the old system's client code first (clients.code),
 * else by name as listed in the template ("Ecobank (Spintex)"), any case or punctuation.
 */
trait FindsClients
{
    /** @var array{codes: array<string, int>, names: array<string, list<int>>, labels: array<int, string>}|null */
    private ?array $clientIndex = null;

    /** "Ecobank (Spintex)" - how a client is named in templates and messages. */
    public static function clientLabel(Client $client): string
    {
        $name = $client->business_name ?: $client->name;

        return trim($name . ($client->branch ? ' (' . $client->branch . ')' : ''));
    }

    /** Client names for the template's dropdown, A to Z. */
    protected function clientList(): array
    {
        $this->indexClients();

        return collect($this->clientIndex['labels'])->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /**
     * @return array{0: ?int, 1: ?string} [client id, error]
     */
    protected function findClient(?string $code, ?string $name): array
    {
        $this->indexClients();

        if ($code !== null) {
            $id = $this->clientIndex['codes'][Str::lower(trim($code))] ?? null;
            if ($id === null) {
                return [null, "No client has the code \"$code\"."];
            }
            if ($name !== null) {
                $byName = $this->clientIndex['names'][self::key($name)] ?? [];
                if ($byName && ! in_array($id, $byName, true)) {
                    return [null, "Client code \"$code\" is " . $this->clientIndex['labels'][$id] . ", not \"$name\"."];
                }
            }

            return [$id, null];
        }
        if ($name === null) {
            return [null, 'Client code or client name is required.'];
        }

        $ids = $this->clientIndex['names'][self::key($name)] ?? [];
        if (count($ids) === 1) {
            return [$ids[0], null];
        }
        if (count($ids) > 1) {
            return [null, "Several clients are called \"$name\": add the branch in brackets, e.g. \"$name (Spintex)\", or use the client code."];
        }
        [, $suggestion] = self::lookup($name, $this->clientIndex['labels']);

        return [null, self::notFound('Client', $name, $suggestion)];
    }

    protected function clientLabelOf(int $id): string
    {
        $this->indexClients();

        return $this->clientIndex['labels'][$id] ?? ('client #' . $id);
    }

    private function indexClients(): void
    {
        if ($this->clientIndex !== null) {
            return;
        }
        $index = ['codes' => [], 'names' => [], 'labels' => []];
        foreach (Client::get(['id', 'code', 'name', 'business_name', 'branch']) as $client) {
            $label = self::clientLabel($client);
            $index['labels'][$client->id] = $label;
            if ($client->code) {
                $index['codes'][Str::lower($client->code)] = $client->id;
            }
            // "Ecobank (Spintex)" or "Ecobank Spintex"; plain "Ecobank" too, which is ambiguous
            // (and reported so) when Ecobank has several branches.
            $index['names'][self::key($label)][] = $client->id;
            $index['names'][self::key($client->business_name ?: $client->name)][] = $client->id;
        }
        foreach ($index['names'] as $k => $ids) {
            $index['names'][$k] = array_values(array_unique($ids));
        }
        $this->clientIndex = $index;
    }
}
