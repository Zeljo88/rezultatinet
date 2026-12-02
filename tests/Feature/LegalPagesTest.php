<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public static function pages(): array
    {
        return [
            ['/pravila-privatnosti', 'Pravila privatnosti', 'Koje podatke prikupljamo?'],
            ['/kolacici', 'Politika kolačića', 'Šta su kolačići?'],
        ];
    }

    #[DataProvider('pages')]
    public function test_policy_renders_in_the_site_layout(string $path, string $title, string $section): void
    {
        $this->withoutVite();
        config(['app.key' => str_repeat('a', 32)]);

        $this->get($path)->assertOk()
            ->assertSee('<title>'.$title.' — rezultati.net</title>', false)
            ->assertSeeText($section)
            ->assertSee('mailto:contact@rezultati.net');
    }
}
