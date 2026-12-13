<?php

namespace App\Services\Payroll;

use App\Exceptions\SigaConnectionException;
use App\Support\SigaContract;
use DomainException;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use PDOException;

final class SigaRows
{
    public const array RECEIPT_CONTEXT_FIELDS = [
        'exercise', 'payroll_code', 'payroll_name', 'period', 'period_start', 'period_end', 'document_number', 'payment_date',
    ];

    public static function receiptContext(array $header): array
    {
        return array_filter(Arr::only($header, self::RECEIPT_CONTEXT_FIELDS), filled(...));
    }

    public static function read(Builder $query, string $view, string ...$order): Generator
    {
        $connection = $query->getConnection();
        $query = clone $query;
        foreach ($order as $column) {
            if (in_array(SigaContract::columns($view)[$column] ?? null, ['text', 'varchar'], true)) {
                $query->orderByRaw($query->getGrammar()->wrap($column).' COLLATE "C"');
            } else {
                $query->orderBy($column);
            }
        }

        $cursor = 'payroll_'.$view;
        try {
            $connection->statement("DECLARE {$cursor} NO SCROLL CURSOR FOR ".$query->toSql(), $query->getBindings());
            do {
                $rows = $connection->select("FETCH FORWARD 1000 FROM {$cursor}");
                foreach ($rows as $row) {
                    yield (array) $row;
                }
            } while ($rows !== []);
            $connection->statement("CLOSE {$cursor}");
        } catch (PDOException $exception) {
            throw SigaConnectionException::fromDatabase($exception, $view);
        }
    }

    /** @return Generator<string, array{?array, list<array>}> */
    public static function documents(iterable $headers, iterable $details, callable $key): Generator
    {
        $groups = self::groups($details, $key);
        $previous = null;
        foreach ($headers as $header) {
            $id = $key($header);
            if ($previous === $id) {
                throw new DomainException('duplicate_document_key');
            }
            $previous = $id;

            while ($groups->valid() && strcmp((string) $groups->key(), $id) < 0) {
                yield $groups->key() => [null, $groups->current()];
                $groups->next();
            }

            $rows = [];
            if ($groups->valid() && (string) $groups->key() === $id) {
                $rows = $groups->current();
                $groups->next();
            }
            yield $id => [$header, $rows];
        }

        while ($groups->valid()) {
            yield $groups->key() => [null, $groups->current()];
            $groups->next();
        }
    }

    /** @return Generator<string, array{array, list<array>}> */
    public static function arcReportDocuments(iterable $rows): Generator
    {
        $documentKey = null;
        $header = null;
        $details = [];
        $previousOrder = 0;

        foreach ($rows as $row) {
            $key = self::key($row['source_document_key'] ?? null);
            $order = (int) ($row['source_row_order'] ?? 0);

            if ($key !== $documentKey) {
                if ($documentKey !== null) {
                    yield $documentKey => [$header, $details];
                }

                $documentKey = $key;
                $header = $row;
                $details = [];
                $previousOrder = 0;
            }

            if ($order < 1 || $order <= $previousOrder) {
                throw new DomainException('invalid_arc_report_row_order');
            }

            $previousOrder = $order;
            $details[] = $row;
        }

        if ($documentKey !== null) {
            yield $documentKey => [$header, $details];
        }
    }

    private static function groups(iterable $rows, callable $key): Generator
    {
        $previous = null;
        $group = [];
        foreach ($rows as $row) {
            $id = $key($row);
            if ($previous !== null && $previous !== $id) {
                yield $previous => $group;
                $group = [];
            }
            $group[] = $row;
            $previous = $id;
        }

        if ($group !== []) {
            yield $previous => $group;
        }
    }

    public static function key(?string $id): string
    {
        if ($id === null || trim($id) === '' || strlen($id) > 255) {
            throw new DomainException('invalid_source_key');
        }

        return $id;
    }

    public static function canonical(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values);
        }

        foreach ($values as &$value) {
            if (is_array($value)) {
                $value = self::canonical($value);
            }
        }

        return $values;
    }
}
