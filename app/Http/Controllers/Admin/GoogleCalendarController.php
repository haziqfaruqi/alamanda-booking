<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendarOAuth;
use Google\Service\Calendar;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class GoogleCalendarController extends Controller
{
    private const REQUEST_KEY = 'google_calendar.request';
    public const PENDING_KEY = 'google_calendar.pending';

    public function connect(Request $request, GoogleCalendarOAuth $oauth): RedirectResponse
    {
        abort_unless($oauth->configured(), 503);

        $state = Str::random(64);
        $request->session()->forget(self::PENDING_KEY);
        $request->session()->put(self::REQUEST_KEY, [
            'state' => $state,
            'user_id' => $request->user()->id,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        $client = $oauth->client();
        $client->setState($state);

        return redirect()->away($client->createAuthUrl());
    }

    public function callback(Request $request, GoogleCalendarOAuth $oauth): RedirectResponse
    {
        abort_unless($oauth->configured(), 503);

        $attempt = $request->session()->pull(self::REQUEST_KEY);
        $state = $request->query('state');
        if (!$attempt || $attempt['user_id'] !== $request->user()->id
            || $attempt['expires_at'] <= time() || !is_string($state)
            || !hash_equals($attempt['state'], $state)) {
            return $this->dashboard('The connection request expired or was invalid. Start again.', 'error');
        }

        $code = $request->query('code');
        if ($request->query('error') || !is_string($code) || $code === '') {
            return $this->dashboard('Google Calendar access was not granted.', 'error');
        }

        $stage = 'token_exchange';
        try {
            $client = $oauth->client();
            $token = $client->fetchAccessTokenWithAuthCode($code);
            $requiredScopes = [Calendar::CALENDAR_EVENTS, Calendar::CALENDAR_CALENDARLIST_READONLY];
            if (empty($token['refresh_token']) || empty($token['access_token'])
                || array_diff($requiredScopes, explode(' ', $token['scope'] ?? ''))) {
                return $this->dashboard('Google did not grant lasting calendar access. Reconnect and allow both permissions.', 'error');
            }

            $stage = 'calendar_list';
            $service = new Calendar($client);
            $calendars = [];
            $options = ['minAccessRole' => 'writer'];
            do {
                $page = $service->calendarList->listCalendarList($options);
                foreach ($page->getItems() ?? [] as $calendar) {
                    $calendars[$calendar->getId()] = $calendar->getSummaryOverride()
                        ?: $calendar->getSummary() ?: $calendar->getId();
                }
                $options['pageToken'] = $page->getNextPageToken();
            } while ($options['pageToken']);
        } catch (\Exception $exception) {
            $context = ['stage' => $stage, 'exception_type' => get_class($exception)];
            if ($exception instanceof RequestException) {
                $context['curl_errno'] = $exception->getHandlerContext()['errno'] ?? null;
                $context['http_status'] = $exception->getResponse()?->getStatusCode();
            } elseif ($exception instanceof \Google\Service\Exception) {
                $context['http_status'] = $exception->getCode();
                $context['google_reason'] = $exception->getErrors()[0]['reason'] ?? null;
            }
            logger()->warning('Google Calendar authorization failed', $context);

            $message = $stage === 'token_exchange'
                ? 'Could not complete Google authorization. Try connecting again.'
                : 'Could not load calendars from Google. Try connecting again.';

            return $this->dashboard($message, 'error');
        }

        if (!$calendars) {
            return $this->dashboard('This Google account has no calendars you can edit.', 'error');
        }

        $request->session()->put(self::PENDING_KEY, [
            'user_id' => $request->user()->id,
            'expires_at' => now()->addMinutes(10)->timestamp,
            'refresh_token' => Crypt::encryptString($token['refresh_token']),
            'calendars' => $calendars,
        ]);

        return $this->dashboard();
    }

    public function select(Request $request, GoogleCalendarOAuth $oauth): RedirectResponse
    {
        abort_unless($oauth->configured(), 503);

        $pending = $request->session()->get(self::PENDING_KEY);
        if (!$pending || $pending['user_id'] !== $request->user()->id || $pending['expires_at'] <= time()) {
            $request->session()->forget(self::PENDING_KEY);

            return $this->dashboard('The calendar selection expired. Connect again.', 'error');
        }

        $validated = $request->validate(['calendar_id' => ['required', 'string', 'max:255']]);
        $calendarId = $validated['calendar_id'];
        if (!isset($pending['calendars'][$calendarId])) {
            return $this->dashboard('Choose a calendar that this Google account can edit.', 'error');
        }

        GoogleCalendarConnection::updateOrCreate(
            ['id' => GoogleCalendarConnection::BOOKING_CONNECTION_ID],
            [
                'calendar_id' => $calendarId,
                'calendar_name' => $pending['calendars'][$calendarId],
                'refresh_token' => Crypt::decryptString($pending['refresh_token']),
            ]
        );
        $request->session()->forget(self::PENDING_KEY);

        return $this->dashboard('Google Calendar connected.');
    }

    private function dashboard(?string $message = null, string $type = 'success'): RedirectResponse
    {
        $response = redirect()->to(route('admin.dashboard').'#google-calendar');

        return $message ? $response->with('google_calendar_'.$type, $message) : $response;
    }
}
