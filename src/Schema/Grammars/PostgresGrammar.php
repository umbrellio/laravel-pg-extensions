<?php

declare(strict_types=1);

namespace Umbrellio\Postgres\Schema\Grammars;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\PostgresGrammar as BasePostgresGrammar;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;
use Umbrellio\Postgres\Compilers\AttachPartitionCompiler;
use Umbrellio\Postgres\Compilers\CheckCompiler;
use Umbrellio\Postgres\Compilers\CreateCompiler;
use Umbrellio\Postgres\Compilers\ExcludeCompiler;
use Umbrellio\Postgres\Compilers\UniqueCompiler;
use Umbrellio\Postgres\Schema\Builders\Constraints\Check\CheckBuilder;
use Umbrellio\Postgres\Schema\Builders\Constraints\Exclude\ExcludeBuilder;
use Umbrellio\Postgres\Schema\Builders\Indexes\Unique\UniqueBuilder;
use Umbrellio\Postgres\Schema\Builders\Indexes\Unique\UniquePartialBuilder;
use Umbrellio\Postgres\Schema\Types\DateRangeType;
use Umbrellio\Postgres\Schema\Types\NumericType;
use Umbrellio\Postgres\Schema\Types\TsRangeType;
use Umbrellio\Postgres\Schema\Types\TsTzRangeType;

class PostgresGrammar extends BasePostgresGrammar
{
    public function compileCreate(Blueprint $blueprint, Fluent $command): string
    {
        $like = $this->getCommandByName($blueprint, 'like');
        $ifNotExists = $this->getCommandByName($blueprint, 'ifNotExists');

        return CreateCompiler::compile(
            $this,
            $blueprint,
            $this->getColumns($blueprint),
            compact('like', 'ifNotExists')
        );
    }

    public function compileChange(Blueprint $blueprint, Fluent $command, ...$args)
    {
        $column = $command->column;
        $this->keepUnchangedAttributes($blueprint, $column, $args[0] ?? $this->connection);
        if ($column->using instanceof Expression) {
            $column->using = $column->using->getValue($this);
        }
        $sql = parent::compileChange($blueprint, $command, ...$args);
        $type = 'alter column ' . $this->wrap($column) . ' type ' . $this->getType($column)
            . $this->modifyCollate($blueprint, $column);
        if (Str::contains($sql, $type . ' using ')) {
            return $sql;
        }
        $using = $column->using ?? $this->wrap($column) . '::' . $this->getType($column);

        return Str::replaceFirst($type, $type . ' using ' . $using, $sql);
    }

    /**
     * @codeCoverageIgnore
     */
    public function compileAttachPartition(Blueprint $blueprint, Fluent $command): string
    {
        return AttachPartitionCompiler::compile($this, $blueprint, $command);
    }

    /**
     * @codeCoverageIgnore
     */
    public function compileDetachPartition(Blueprint $blueprint, Fluent $command): string
    {
        return sprintf(
            'alter table %s detach partition %s',
            $this->wrapTable($blueprint),
            $command->get('partition')
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public function compileCreateView(Blueprint $blueprint, Fluent $command): string
    {
        $materialize = $command->get('materialize') ? 'materialized' : '';
        return implode(' ', array_filter([
            'create',
            $materialize,
            'view',
            $this->wrapTable($command->get('view')),
            'as',
            $command->get('select'),
        ]));
    }

    /**
     * @codeCoverageIgnore
     */
    public function compileDropView(Blueprint $blueprint, Fluent $command): string
    {
        return 'drop view ' . $this->wrapTable($command->get('view'));
    }

    /**
     * @codeCoverageIgnore
     */
    public function compileViewExists(): string
    {
        return 'select * from information_schema.views where table_schema = ? and table_name = ?';
    }

    /**
     * @codeCoverageIgnore
     */
    public function compileForeignKeysListing(string $tableName): string
    {
        return sprintf("
            SELECT
                kcu.column_name as source_column_name,
                ccu.table_name AS target_table_name,
                ccu.column_name AS target_column_name
            FROM
                information_schema.table_constraints AS tc
                    JOIN information_schema.key_column_usage AS kcu
                         ON tc.constraint_name = kcu.constraint_name
                             AND tc.table_schema = kcu.table_schema
                    JOIN information_schema.constraint_column_usage AS ccu
                         ON ccu.constraint_name = tc.constraint_name
                             AND ccu.table_schema = tc.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY' AND tc.table_name='%s';
        ", $tableName);
    }

    /**
     * @codeCoverageIgnore
     */
    public function compileViewDefinition(): string
    {
        return 'select view_definition from information_schema.views where table_schema = ? and table_name = ?';
    }

    public function compileUniquePartial(Blueprint $blueprint, UniqueBuilder $command): string|array
    {
        $constraints = $command->get('constraints');
        if ($constraints instanceof UniquePartialBuilder) {
            return UniqueCompiler::compile($this, $blueprint, $command, $constraints);
        }
        return $this->compileUnique($blueprint, $command);
    }

    public function compileExclude(Blueprint $blueprint, ExcludeBuilder $command): string
    {
        return ExcludeCompiler::compile($this, $blueprint, $command);
    }

    public function compileCheck(Blueprint $blueprint, CheckBuilder $command): string
    {
        return CheckCompiler::compile($this, $blueprint, $command);
    }

    protected function typeNumeric(Fluent $column): string
    {
        $type = NumericType::TYPE_NAME;
        $precision = $column->get('precision');
        $scale = $column->get('scale');

        if ($precision && $scale) {
            return "{$type}({$precision}, {$scale})";
        }

        if ($precision) {
            return "{$type}({$precision})";
        }

        return $type;
    }

    protected function typeTsrange(Fluent $column): string
    {
        return TsRangeType::TYPE_NAME;
    }

    protected function typeTstzrange(Fluent $column): string
    {
        return TsTzRangeType::TYPE_NAME;
    }

    protected function typeDaterange(Fluent $column): string
    {
        return DateRangeType::TYPE_NAME;
    }

    private function keepUnchangedAttributes(Blueprint $blueprint, Fluent $column, Connection $connection): void
    {
        $attributes = $column->getAttributes();
        $keepNullable = ! array_key_exists('nullable', $attributes);
        $keepDefault = ! array_key_exists('default', $attributes) && ! $column->useCurrent;
        $keepComment = ! array_key_exists('comment', $attributes);
        if (! $keepNullable && ! $keepDefault && ! $keepComment) {
            return;
        }

        $current = collect($connection->getSchemaBuilder()->getColumns($blueprint->getTable()))
            ->firstWhere('name', $column->name);
        if ($current === null) {
            return;
        }

        if ($keepNullable) {
            $column->nullable = $current['nullable'];
        }
        if ($keepDefault) {
            $column->default = $this->getUnchangedDefault($column, $current['default']);
        }
        if ($keepComment) {
            $column->comment = $current['comment'];
        }
    }

    private function getUnchangedDefault(Fluent $column, ?string $default): ?Expression
    {
        if ($default === null) {
            return null;
        }
        if (str_starts_with($default, 'nextval(')) {
            return in_array($column->type, $this->serials, true) ? new Expression($default) : null;
        }

        return new Expression(preg_replace("/^('(?:[^']|'')*')::[^']+$/", '$1', $default));
    }
}
