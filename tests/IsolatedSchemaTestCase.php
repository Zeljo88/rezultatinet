<?php

namespace Tests;

abstract class IsolatedSchemaTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // These fixtures create their own tables even when CI uses a preloaded MariaDB schema.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
        ]);
    }
}
