<section id="google-calendar" class="border rounded-3 bg-white p-3 mb-4" aria-labelledby="google-calendar-title">
    @if (session('google_calendar_error'))
        <p class="alert alert-danger py-2 mb-3" role="alert">{{ session('google_calendar_error') }}</p>
    @endif
    @if (session('google_calendar_success'))
        <p class="alert alert-success py-2 mb-3" role="status">{{ session('google_calendar_success') }}</p>
    @endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="text-break">
            <h2 id="google-calendar-title" class="h6 fw-bold mb-1">Google Calendar</h2>
            <p class="small text-muted mb-0">
                @if ($calendarConnection)
                    Booking calendar: {{ $calendarConnection->calendar_name }}
                @elseif ($calendarConfigured)
                    Connect the calendar Alamanda uses for booking events and availability.
                @else
                    Google sign-in requires OAuth setup on the server.
                @endif
            </p>
        </div>
        @if ($calendarConfigured && !$writableCalendars)
            <form method="POST" action="{{ route('admin.google-calendar.connect') }}">
                @csrf
                <button class="btn btn-outline-primary btn-sm" type="submit">
                    {{ $calendarConnection ? 'Reconnect Google Calendar' : 'Connect Google Calendar' }}
                </button>
            </form>
        @endif
    </div>

    @if ($writableCalendars)
        <form class="mt-3" method="POST" action="{{ route('admin.google-calendar.select') }}">
            @csrf
            <label for="booking-calendar" class="form-label fw-semibold">Booking calendar</label>
            <div class="d-flex flex-wrap align-items-start gap-2">
                <select id="booking-calendar" name="calendar_id" class="form-select w-auto mw-100" required>
                    <option value="">Choose a calendar</option>
                    @foreach ($writableCalendars as $calendarId => $calendarName)
                        <option value="{{ $calendarId }}">{{ $calendarName }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary">Save calendar</button>
            </div>
            @error('calendar_id')
                <p class="small text-danger mt-2 mb-0" role="alert">{{ $message }}</p>
            @enderror
            @if ($calendarConnection || config('services.google.calendar_id'))
                <p class="small text-muted mt-2 mb-0">Choose your existing booking calendar to keep syncing its events.</p>
            @endif
        </form>
    @endif
</section>
