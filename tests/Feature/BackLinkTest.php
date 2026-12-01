<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * <x-back-link>: the "← Parent page" link at the top of child pages.
 */
class BackLinkTest extends TestCase
{
    private function render(string $current, ?string $referer): string
    {
        $request = Request::create($current, 'GET', [], [], [], $referer ? ['HTTP_REFERER' => $referer] : []);
        $this->app->instance('request', $request);
        app('url')->setRequest($request);

        return Blade::render('<x-back-link :href="$href" label="Expenses" />', ['href' => 'http://localhost/expense']);
    }

    private function href(string $html): string
    {
        preg_match('/href="([^"]*)"/', $html, $m);

        return html_entity_decode($m[1] ?? '');
    }

    public function test_goes_to_the_fixed_parent_by_default(): void
    {
        $html = $this->render('/expense/list', null);

        $this->assertSame('http://localhost/expense', $this->href($html));
        $this->assertStringContainsString('bx-arrow-back', $html);
        $this->assertStringContainsString('Expenses', $html);
    }

    public function test_keeps_the_filters_when_the_user_came_from_that_parent(): void
    {
        $html = $this->render('/expense/list', 'http://localhost/expense?month=2026-10&page=2');

        $this->assertSame('http://localhost/expense?month=2026-10&page=2', $this->href($html));
    }

    public function test_ignores_a_previous_page_that_is_not_the_parent(): void
    {
        $this->assertSame('http://localhost/expense', $this->href($this->render('/expense/list', 'http://localhost/home?x=1')));
        // After a form on the page itself was submitted, the previous page is the page itself.
        $this->assertSame('http://localhost/expense', $this->href($this->render('/expense/list', 'http://localhost/expense/list?page=2')));
    }
}
