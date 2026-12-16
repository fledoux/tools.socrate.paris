<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PublicSite;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiteIconTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const SITE = 'https://93.184.216.34';

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><circle r="9"/></svg>';

    public function test_icon_lookup_requires_login(): void
    {
        $this->get(route('applications.icon', ['site' => self::SITE]))->assertRedirect(route('dashboard'));
    }

    public function test_declared_svg_wins_over_png_and_ico_and_is_cached(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            self::SITE.'/' => Http::response('<base href="/assets/"><link rel="shortcut icon" href="/small.ico">
                <link rel="apple-touch-icon" href="/large.png" sizes="512x512"><link rel="icon" href="brand.svg?v=3">'),
            self::SITE.'/assets/brand.svg?v=3' => Http::response(self::SVG),
        ]);
        $path = route('applications.icon', ['site' => self::SITE]);

        $this->actingAs(User::factory()->create())->get($path)->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertContent(self::SVG);
        $this->get($path)->assertOk()->assertContent(self::SVG);
        Http::assertSentCount(2);
    }

    public function test_invalid_svg_and_login_html_fall_back_to_largest_manifest_png_before_ico(): void
    {
        $png = UploadedFile::fake()->image('logo.png', 128, 128)->get();
        Http::preventStrayRequests();
        Http::fake([
            self::SITE.'/' => Http::response('<link rel="icon" href="/unsafe.svg"><link rel="manifest" href="/app/icons.json">
                <link rel="icon" sizes="16x16" href="/small.png"><link rel="icon" href="/logo.ico">'),
            self::SITE.'/app/icons.json' => Http::response(['icons' => [['src' => 'large.png', 'sizes' => '128x128']]]),
            self::SITE.'/unsafe.svg' => Http::response('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            self::SITE.'/favicon.svg' => Http::response('<html>Connexion</html>'),
            self::SITE.'/app/large.png' => Http::response($png),
        ]);

        $this->actingAs(User::factory()->create())->get(route('applications.icon', ['site' => self::SITE]))
            ->assertOk()->assertHeader('Content-Type', 'image/png')->assertContent($png);
        Http::assertSentCount(5);
    }

    public function test_ico_is_used_only_after_svg_and_png_fail(): void
    {
        $png = UploadedFile::fake()->image('icon.png', 32, 32)->get();
        $ico = pack('vvvCCCCvvVV', 0, 1, 1, 32, 32, 0, 0, 1, 32, strlen($png), 22).$png;
        Http::preventStrayRequests();
        Http::fake([
            self::SITE.'/' => Http::response('', 403),
            self::SITE.'/favicon.svg' => Http::response('', 404),
            self::SITE.'/favicon.png' => Http::response('invalid'),
            self::SITE.'/favicon.ico' => Http::response($ico),
        ]);

        $this->actingAs(User::factory()->create())->get(route('applications.icon', ['site' => self::SITE]))
            ->assertOk()->assertHeader('Content-Type', 'image/x-icon')->assertContent($ico);
        Http::assertSentCount(4);
    }

    public function test_contacts_uses_its_product_icon_when_the_directory_requires_sign_in(): void
    {
        $site = $this->partialMock(PublicSite::class);
        $site->shouldReceive('fetch')->once()->with('https://contacts.google.com/', true)->andReturnNull();
        $svg = 'https://fonts.gstatic.com/s/i/productlogos/contacts_2022/v1/192px.svg';
        $site->shouldReceive('fetch')->once()->with($svg)->andReturn(['url' => $svg, 'body' => self::SVG]);

        $this->actingAs(User::factory()->create())->get(route('applications.icon', ['site' => 'https://contacts.google.com']))
            ->assertOk()->assertContent(self::SVG);
    }

    public function test_a_login_redirect_cannot_replace_the_site_icon_with_the_login_providers_logo(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            self::SITE.'/' => Http::response('', 302, ['Location' => 'https://1.1.1.1/login']),
            self::SITE.'/favicon.svg' => Http::response('', 301, ['Location' => '/assets/brand.svg']),
            self::SITE.'/assets/brand.svg' => Http::response(self::SVG),
        ]);

        $this->actingAs(User::factory()->create())->get(route('applications.icon', ['site' => self::SITE]))
            ->assertOk()->assertContent(self::SVG);
        Http::assertSentCount(3);
    }

    public function test_private_addresses_and_redirects_are_never_requested(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            self::SITE.'/' => Http::response('<link rel="icon" href="https://10.0.0.1/icon.svg">'),
            self::SITE.'/favicon.svg' => Http::response('', 302, ['Location' => 'https://127.0.0.1/file']),
            self::SITE.'/favicon.png' => Http::response('', 404),
            self::SITE.'/favicon.ico' => Http::response('', 404),
        ]);
        $this->actingAs(User::factory()->create());

        foreach (['http://127.0.0.1', 'https://169.254.169.254', 'file:///test', 'https://user:pass@example.org', self::SITE] as $site) {
            $this->get(route('applications.icon', ['site' => $site]))->assertNotFound();
        }
        Http::assertSentCount(4);
    }
}
