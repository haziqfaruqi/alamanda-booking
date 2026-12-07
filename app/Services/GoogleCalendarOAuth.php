<?php

namespace App\Services;

use App\Models\GoogleCalendarConnection;
use Google\Client;
use Google\Service\Calendar;
use GuzzleHttp\Client as HttpClient;

class GoogleCalendarOAuth
{
    public function configured(): bool
    {
        return filled(config('services.google.calendar_client_id'))
            && filled(config('services.google.calendar_client_secret'))
            && filled(config('services.google.calendar_redirect_uri'));
    }

    public function connection(): ?GoogleCalendarConnection
    {
        return $this->configured()
            ? GoogleCalendarConnection::find(GoogleCalendarConnection::BOOKING_CONNECTION_ID)
            : null;
    }

    public function client(): Client
    {
        $client = new Client();
        $client->setApplicationName('Alamanda Houseboat');
        $client->setClientId(config('services.google.calendar_client_id'));
        $client->setClientSecret(config('services.google.calendar_client_secret'));
        $client->setRedirectUri(config('services.google.calendar_redirect_uri'));
        $client->setScopes([Calendar::CALENDAR_EVENTS, Calendar::CALENDAR_CALENDARLIST_READONLY]);
        $client->setAccessType('offline');
        $client->setPrompt('select_account consent');

        $caBundle = config('services.google.calendar_ca_bundle');
        if (filled($caBundle)) {
            $client->setHttpClient(new HttpClient(['verify' => $caBundle]));
        }

        return $client;
    }
}
