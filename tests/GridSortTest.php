<?php

use Arcplg\Admin\Auth\Database\Administrator;
use Arcplg\Admin\Grid;
use Arcplg\Admin\Grid\Column\Sorter;
use Arcplg\Admin\Grid\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Models\User as UserModel;

class GridSortTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->be(Administrator::first(), 'admin');
    }

    public function testNormalizeSortAcceptsValidSort()
    {
        $this->assertSame(
            ['column' => 'id', 'type' => 'desc'],
            Model::normalizeSort(['column' => 'id', 'type' => 'desc'])
        );

        $this->assertSame(
            ['column' => 'data.json.field', 'type' => 'asc', 'cast' => 'UNSIGNED'],
            Model::normalizeSort(['column' => 'data.json.field', 'type' => 'ASC', 'cast' => 'unsigned'])
        );

        $this->assertSame(
            ['column' => 'id', 'type' => 'asc'],
            Model::normalizeSort(['column' => 'id', 'type' => 'asc', 'cast' => ''])
        );
    }

    public static function invalidSortProvider(): array
    {
        return [
            'not an array'            => ['id'],
            'no column'               => [['type' => 'asc']],
            'no type'                 => [['column' => 'id']],
            'type is not asc/desc'    => [['column' => 'id', 'type' => 'asc, (SELECT 1)']],
            'type is an array'        => [['column' => 'id', 'type' => ['asc']]],
            'column with parenthesis' => [['column' => 'id)', 'type' => 'asc']],
            'column with quote'       => [['column' => "data.a')), (SELECT 1) -- ", 'type' => 'asc']],
            'column with newline'     => [['column' => "id\n", 'type' => 'asc']],
            'column is an array'      => [['column' => ['id'], 'type' => 'asc']],
            'cast injection'          => [['column' => '1', 'type' => 'asc', 'cast' => "SIGNED), concat(CASE WHEN (1=1) THEN id END, ''"]],
            'unknown cast'            => [['column' => 'id', 'type' => 'asc', 'cast' => 'BINARY']],
            'cast is an array'        => [['column' => 'id', 'type' => 'asc', 'cast' => ['SIGNED']]],
        ];
    }

    #[DataProvider('invalidSortProvider')]
    public function testNormalizeSortRejectsInvalidSort($sort)
    {
        $this->assertNull(Model::normalizeSort($sort));
    }

    public static function injectedSortProvider(): array
    {
        return [
            'cast'          => [['column' => '1', 'type' => 'asc', 'cast' => "SIGNED), concat(CASE WHEN (1=1) THEN id END, ''"], 'CASE WHEN'],
            'cast with SET' => [['column' => '1', 'type' => 'asc', 'cast' => "SIGNED), concat(CASE WHEN (1=1) THEN id END, ''); SET @a=1; --"], 'SET @a'],
            'json column'   => [['column' => "data.a')), (SELECT 1) -- ", 'type' => 'asc'], 'SELECT 1'],
            'type'          => [['column' => 'id', 'type' => 'asc, (SELECT 1)'], 'SELECT 1'],
            // With a cast the type goes into orderByRaw() instead of the direction check of orderBy().
            'type with cast' => [['column' => 'id', 'type' => 'asc, (SELECT 1)', 'cast' => 'SIGNED'], 'SELECT 1'],
        ];
    }

    // The grid model is built directly: through the admin page an exception is rendered inside a 200 response
    // and DB::listen() does not see the failed query, so an injection would go unnoticed.
    #[DataProvider('injectedSortProvider')]
    public function testInjectedSortIsNotSentToTheDatabase(array $sort, string $marker)
    {
        $queries = $this->buildGridQueries($sort);

        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsStringIgnoringCase($marker, $sql);
        }
        $this->assertSame([], $this->ordersBy($queries), 'an invalid sort parameter must not sort');
    }

    public function testValidSortIsApplied()
    {
        $orders = $this->ordersBy($this->buildGridQueries(['column' => 'id', 'type' => 'desc']));

        $this->assertMatchesRegularExpression('/order by ["`]id["`] desc/i', implode("\n", $orders));
    }

    public function testValidSortWithCastIsApplied()
    {
        $orders = $this->ordersBy($this->buildGridQueries(['column' => 'id', 'type' => 'desc', 'cast' => 'unsigned']));

        $this->assertStringContainsStringIgnoringCase('order by CAST(id AS UNSIGNED) desc', implode("\n", $orders));
    }

    public function testValidJsonColumnSortIsApplied()
    {
        $orders = $this->ordersBy($this->buildGridQueries(['column' => 'data.json.field', 'type' => 'asc']));

        $this->assertStringContainsStringIgnoringCase("order by JSON_EXTRACT(data, '$.json.field') asc", implode("\n", $orders));
    }

    public function testSorterDoesNotPrintAnInvalidType()
    {
        $this->app['request']->query->replace(['_sort' => ['column' => 'id', 'type' => 'desc" onmouseover="alert(1)']]);

        $html = (new Sorter('_sort', 'id', null))->render();

        $this->assertStringNotContainsString('onmouseover', $html);
        $this->assertStringContainsString('class="fa fa-fw fa-sort"', $html);
    }

    public function testSorterShowsTheCurrentSort()
    {
        $this->app['request']->query->replace(['_sort' => ['column' => 'id', 'type' => 'desc']]);

        $this->assertStringContainsString('fa-sort-amount-desc', (new Sorter('_sort', 'id', null))->render());
    }

    /**
     * Build the grid model for a request with the given sort parameter and return the SQL it ran.
     */
    protected function buildGridQueries(array $sort): array
    {
        // Rows are needed: with an empty table the paginator only runs the count query, without ORDER BY.
        factory(UserModel::class, 3)->create();

        $this->app['request']->query->replace(['_sort' => $sort]);

        $grid = new Grid(new UserModel());

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $grid->model()->buildData(false);

        return $queries;
    }

    /**
     * The queries that contain an ORDER BY clause.
     */
    protected function ordersBy(array $queries): array
    {
        return array_values(array_filter($queries, function ($sql) {
            return stripos($sql, 'order by') !== false;
        }));
    }
}
