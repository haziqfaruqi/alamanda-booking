<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleCalendarConnection extends Model
{
    public const BOOKING_CONNECTION_ID = 1;

    public $timestamps = false;

    protected $fillable = ['id', 'calendar_id', 'calendar_name', 'refresh_token'];

    protected $casts = ['refresh_token' => 'encrypted'];

    protected $hidden = ['refresh_token'];
}
