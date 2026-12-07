<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\GoogleCalendarController;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Services\GoogleCalendarOAuth;
use App\Services\GoogleCalendarService;
use Google\Service\Calendar;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GoogleCalendarConnectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'services.google.calendar_client_id' => 'test-client',
            'services.google.calendar_client_secret' => 'test-secret',
            'services.google.calendar_redirect_uri' => 'http://localhost:8000/admin/google-calendar/callback',
        ]);
    }

    public function test_customers_cannot_connect_a_calendar(): void
    {
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'user']))
            ->post(route('admin.google-calendar.connect'))
            ->assertForbidden();
    }

    public function test_callback_rejects_invalid_state(): void
    {
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'admin']))
            ->get(route('admin.google-calendar.callback', ['state' => 'invalid', 'code' => 'test-code']))
            ->assertRedirect(route('admin.dashboard').'#google-calendar')
            ->assertSessionHas('google_calendar_error')
            ->assertSessionMissing(GoogleCalendarController::PENDING_KEY);
    }

    public function test_admin_can_authorize_google_and_save_a_writable_calendar(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('Requires PDO SQLite for the isolated connection database.');
        }

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $migration = require database_path('migrations/2026_12_08_000000_create_google_calendar_connections_table.php');
        $migration->up();

        $oauth = new GoogleCalendarOAuth();
        $googleClient = $oauth->client();
        $googleClient->setHttpClient(new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'expires_in' => 3600,
                'scope' => Calendar::CALENDAR_EVENTS.' '.Calendar::CALENDAR_CALENDARLIST_READONLY,
            ])),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'items' => [['id' => 'booking@example.com', 'summary' => 'Houseboat bookings', 'accessRole' => 'writer']],
            ])),
        ]))]));
        $this->mock(GoogleCalendarOAuth::class, function ($mock) use ($googleClient) {
            $mock->shouldReceive('configured')->andReturn(true);
            $mock->shouldReceive('client')->twice()->andReturn($googleClient);
        });

        $response = $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'admin']))
            ->post(route('admin.google-calendar.connect'));
        $response->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('offline', $query['access_type']);

        $this->get(route('admin.google-calendar.callback', ['state' => $query['state'], 'code' => 'test-code']))
            ->assertRedirect(route('admin.dashboard').'#google-calendar')
            ->assertSessionHas(GoogleCalendarController::PENDING_KEY.'.calendars', [
                'booking@example.com' => 'Houseboat bookings',
            ]);

        $this->post(route('admin.google-calendar.select'), ['calendar_id' => 'booking@example.com'])
            ->assertRedirect(route('admin.dashboard').'#google-calendar')
            ->assertSessionHas('google_calendar_success')
            ->assertSessionMissing(GoogleCalendarController::PENDING_KEY);

        $this->assertSame('booking@example.com', $oauth->connection()->calendar_id);
        $storedToken = DB::table('google_calendar_connections')
            ->where('id', GoogleCalendarConnection::BOOKING_CONNECTION_ID)->value('refresh_token');
        $this->assertNotSame('test-refresh-token', $storedToken);
        $this->assertSame('test-refresh-token', Crypt::decryptString($storedToken));

        $history = [];
        $googleResponses = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'access_token' => 'background-access-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ])),
            new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'booking-event'])),
        ]);
        $handler = HandlerStack::create($googleResponses);
        $handler->push(Middleware::history($history));
        $backgroundClient = $oauth->client();
        $backgroundClient->setHttpClient(new Client(['handler' => $handler]));
        $backgroundOAuth = $this->mock(GoogleCalendarOAuth::class, function ($mock) use ($oauth, $backgroundClient) {
            $mock->shouldReceive('connection')->once()->andReturn($oauth->connection());
            $mock->shouldReceive('client')->once()->andReturn($backgroundClient);
        });

        $event = (new GoogleCalendarService($backgroundOAuth))->createBookingEvent([
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
        ]);

        $this->assertSame('booking-event', $event?->getId());
        $this->assertStringContainsString('refresh_token=test-refresh-token', (string) $history[0]['request']->getBody());
        $this->assertSame('/calendar/v3/calendars/booking%40example.com/events', $history[1]['request']->getUri()->getPath());
        $this->assertSame('Bearer background-access-token', $googleResponses->getLastRequest()->getHeaderLine('Authorization'));
    }
}
