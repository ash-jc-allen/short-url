<?php

namespace AshAllenDesign\ShortURL\Tests\Unit\Controllers;

use AshAllenDesign\ShortURL\Events\ShortURLVisited;
use AshAllenDesign\ShortURL\Models\ShortURL;
use AshAllenDesign\ShortURL\Models\ShortURLVisit;
use AshAllenDesign\ShortURL\Tests\Unit\TestCase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ShortURLControllerTest extends TestCase
{
    #[Test]
    public function request_is_aborted_with_http_404_if_the_short_url_cannot_be_found(): void
    {
        $this->get('/short/INVALID')->assertNotFound();
    }

    #[Test]
    public function visitor_is_redirected_to_the_destination_url(): void
    {
        ShortURL::create([
            'destination_url' => 'https://google.com',
            'default_short_url' => config('short-url.default_url').'/short/12345',
            'url_key' => '12345',
            'single_use' => true,
            'track_visits' => true,
            'redirect_status_code' => 301,
            'activated_at' => now()->subMinute(),
        ]);

        $this->get('/short/12345')->assertStatus(301)->assertRedirect('https://google.com');
    }

    #[Test]
    public function event_is_dispatched_when_the_short_url_is_visited(): void
    {
        Event::fake();

        $shortURL = ShortURL::create([
            'destination_url' => 'https://google.com',
            'default_short_url' => config('short-url.default_url').'/short/12345',
            'url_key' => '12345',
            'single_use' => true,
            'forward_query_params' => false,
            'track_visits' => true,
            'redirect_status_code' => 301,
            'track_ip_address' => true,
            'track_operating_system' => true,
            'track_operating_system_version' => false,
            'track_browser' => true,
            'track_browser_version' => true,
            'track_referer_url' => false,
            'track_device_type' => true,
            'activated_at' => now()->subMinute(),
            'deactivated_at' => null,
        ]);

        $this->get('/short/12345')->assertStatus(301)->assertRedirect('https://google.com');

        // Get the visit that was just logged.
        $visit = ShortURLVisit::first();

        Event::assertDispatched(ShortURLVisited::class, function (ShortURLVisited $event) use ($shortURL, $visit) {
            if ($shortURL->toArray() != $event->shortURL->fresh()->toArray()) {
                return false;
            }

            if ($visit->toArray() != $event->shortURLVisit->fresh()->toArray()) {
                return false;
            }

            return true;
        });
    }

    #[Test]
    public function visitor_is_redirected_with_correct_status_code(): void
    {
        ShortURL::create([
            'destination_url' => 'https://google.com',
            'default_short_url' => config('short-url.default_url').'/short/12345',
            'url_key' => '12345',
            'single_use' => true,
            'track_visits' => true,
            'redirect_status_code' => 302,
            'activated_at' => now()->subMinute(),
        ]);

        $this->get('/short/12345')->assertStatus(302)->assertRedirect('https://google.com');
    }

    #[Test]
    public function request_is_aborted_if_the_activation_date_is_in_the_future(): void
    {
        ShortURL::create([
            'destination_url' => 'https://google.com',
            'default_short_url' => config('short-url.default_url').'/short/12345',
            'url_key' => '12345',
            'single_use' => true,
            'track_visits' => true,
            'redirect_status_code' => 302,
            'activated_at' => now()->addMinute(),
            'deactivated_at' => null,
        ]);

        $this->get('/short/12345')->assertNotFound();
    }

    #[Test]
    public function request_is_aborted_if_the_deactivation_date_is_in_the_past(): void
    {
        ShortURL::create([
            'destination_url' => 'https://google.com',
            'default_short_url' => config('short-url.default_url').'/short/12345',
            'url_key' => '12345',
            'single_use' => true,
            'track_visits' => true,
            'redirect_status_code' => 302,
            'activated_at' => now()->subMinutes(2),
            'deactivated_at' => now()->subMinute(),
        ]);

        $this->get('/short/12345')->assertNotFound();
    }

    #[Test]
    public function visitor_is_redirected_to_the_destination_url_if_the_deactivation_date_is_in_the_future(): void
    {
        ShortURL::create([
            'destination_url' => 'https://google.com',
            'default_short_url' => config('short-url.default_url').'/short/12345',
            'url_key' => '12345',
            'single_use' => true,
            'track_visits' => true,
            'redirect_status_code' => 302,
            'activated_at' => now()->subMinute(),
            'deactivated_at' => now()->addMinute(),
        ]);

        $this->get('/short/12345')->assertStatus(302)->assertRedirect('https://google.com');
    }

    #[Test]
    public function visitor_is_redirected_to_the_destination_without_source_query_parameters_if_option_set_to_false(): void
    {
        ShortURL::create([
            'destination_url' => 'https://google.com?param1=abc',
            'default_short_url' => config('short-url.default_url').'/short/12345',
            'url_key' => '12345',
            'forward_query_params' => false,
            'redirect_status_code' => 301,
            'single_use' => true,
            'track_visits' => true,
        ]);

        $this->get('/short/12345?param1=test&param2=test2')->assertStatus(301)->assertRedirect('https://google.com?param1=abc');
    }

    #[Test]
    public function destination_query_and_fragment_are_preserved_when_query_forwarding_is_disabled(): void
    {
        ShortURL::query()->create([
            'destination_url' => 'https://google.com/page?param1=hello#section',
            'default_short_url' => config('short-url.default_url').'/short/12345',
            'url_key' => '12345',
            'forward_query_params' => false,
            'redirect_status_code' => 301,
            'single_use' => true,
            'track_visits' => true,
        ]);

        $this->get('/short/12345?param2=abc')
            ->assertStatus(301)
            ->assertRedirect('https://google.com/page?param1=hello#section');
    }

    #[Test]
    #[DataProvider('forwardQueryParamsProvider')]
    public function visitor_is_redirected_to_the_destination_with_source_query_parameters_if_option_set_to_true(
        string $shortUrl,
        string $requestUrl,
        string $destinationUrl,
        string $expectedDestinationUrl
    ): void {
        ShortURL::query()->create([
            'destination_url' => $destinationUrl,
            'default_short_url' => $shortUrl,
            'url_key' => '12345',
            'forward_query_params' => true,
            'redirect_status_code' => 301,
            'single_use' => true,
            'track_visits' => true,
        ]);

        $this->get($requestUrl)->assertStatus(301)->assertRedirect($expectedDestinationUrl);
    }

    public static function forwardQueryParamsProvider(): array
    {
        return [
            [
                '/short/12345',
                '/short/12345?param1=test&param2=test2',
                'https://google.com?param1=abc',
                'https://google.com?param1=abc&param1=test&param2=test2',
            ],
            [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com',
                'https://google.com?param1=abc',
            ],
            [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com?param1=hello',
                'https://google.com?param1=hello&param1=abc',
            ],
            [
                '/short/12345',
                '/short/12345?param3=abc',
                'https://google.com?param1=hello&param2=123',
                'https://google.com?param1=hello&param2=123&param3=abc',
            ],
            [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page#section',
                'https://google.com/page?param1=abc#section',
            ],
            [
                '/short/12345',
                '/short/12345?param2=abc',
                'https://google.com/page?param1=hello#section',
                'https://google.com/page?param1=hello&param2=abc#section',
            ],
            'empty fragment' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page#',
                'https://google.com/page?param1=abc#',
            ],
            'zero fragment' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page#0',
                'https://google.com/page?param1=abc#0',
            ],
            'fragment containing query delimiters and another hash' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page#section?x=1&y=2#tail',
                'https://google.com/page?param1=abc#section?x=1&y=2#tail',
            ],
            'encoded hashes are preserved' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/a%23b?x=%23#part%23two',
                'https://google.com/a%23b?x=%23&param1=abc#part%23two',
            ],
            'empty query without fragment' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page?',
                'https://google.com/page?param1=abc',
            ],
            'empty query with fragment' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page?#section',
                'https://google.com/page?param1=abc#section',
            ],
            'zero query without fragment' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page?0',
                'https://google.com/page?0&param1=abc',
            ],
            'zero query with fragment' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page?0#section',
                'https://google.com/page?0&param1=abc#section',
            ],
            'question mark at the end of an existing query value' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page?x=?#section',
                'https://google.com/page?x=?&param1=abc#section',
            ],
            'no incoming query preserves existing query and empty fragment' => [
                '/short/12345',
                '/short/12345',
                'https://google.com/page?param1=hello#',
                'https://google.com/page?param1=hello#',
            ],
            'duplicate query keys with fragment' => [
                '/short/12345',
                '/short/12345?param1=abc',
                'https://google.com/page?param1=hello#section',
                'https://google.com/page?param1=hello&param1=abc#section',
            ],
            'incoming encoded delimiters stay in the query' => [
                '/short/12345',
                '/short/12345?param1=a%23b%26c%3Fd',
                'https://google.com/page#section',
                'https://google.com/page?param1=a%23b%26c%3Fd#section',
            ],
        ];
    }
}
