<?php

namespace App\Http\Controllers;

use App\Domain\Monitoring\DashboardStats;
use App\Domain\Monitoring\MetricsExporter;
use App\Domain\Monitoring\SystemStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Prometheus\RenderTextFormat;

class MonitoringController extends Controller
{
    /**
     * 200 when the database and Redis answer, otherwise 503; the workers and the scheduler are reported (D-61, D-85).
     */
    public function ready(SystemStatus $status): JsonResponse
    {
        $report = $status->report();

        return response()->json($report, $report['status'] === 'ready' ? 200 : 503);
    }

    /**
     * For Prometheus, which sends the static token as a bearer token (D-46, D-61). The token is checked before anything
     * that needs Redis is resolved, so a wrong token is refused even while Redis is down.
     */
    public function metrics(Request $request): Response
    {
        $token = (string) config('monitoring.metrics_token');

        if ($token === '' || ! hash_equals($token, (string) $request->bearerToken())) {
            return response('Unauthorized', 401, ['WWW-Authenticate' => 'Bearer']);
        }

        return response(app(MetricsExporter::class)->render(), 200, ['Content-Type' => RenderTextFormat::MIME_TYPE]);
    }

    /**
     * Polled every second by the dashboard (D-14).
     */
    public function dashboard(DashboardStats $stats): JsonResponse
    {
        return response()->json(['data' => $stats->snapshot()]);
    }
}
