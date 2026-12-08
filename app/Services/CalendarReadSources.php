<?php
namespace App\Services;
use Illuminate\Support\Collection;
// Authorized, request-local rows already loaded by DashboardInsights.
// Not accepted from HTTP input and never shared across accounts/requests.
final readonly class CalendarReadSources
{
    public function __construct(public int $owner,public Collection $health,public Collection $paddocks,public Collection $history){}
}
