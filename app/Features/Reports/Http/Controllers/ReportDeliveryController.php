<?php

namespace App\Features\Reports\Http\Controllers;

use App\Features\Reports\Services\ConsolidatedReportService;
use App\Features\Reports\Services\ReportDeliveryService;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\ReportRecipient;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReportDeliveryController extends Controller
{
    public function finalize(
        Request $request,
        Team $current_team,
        Report $report,
        ConsolidatedReportService $reports,
        ReportDeliveryService $delivery,
    ): RedirectResponse {
        $this->authorizeAdmin($request);
        $report = $reports->scopedReport($current_team, $report->id);
        $delivery->finalize($current_team, $report, $request->user());

        $message = 'Relatório finalizado e envios enfileirados.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back()->with('success', $message);
    }

    public function resend(
        Request $request,
        Team $current_team,
        Report $report,
        ConsolidatedReportService $reports,
        ReportDeliveryService $delivery,
    ): RedirectResponse {
        $this->authorizeAdmin($request);
        $report = $reports->scopedReport($current_team, $report->id);
        $delivery->resend($current_team, $report, $request->user());

        $message = 'Reenvio enfileirado.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back()->with('success', $message);
    }

    public function usedEmails(
        Request $request,
        Team $current_team,
        Report $report,
        ConsolidatedReportService $reports,
        ReportDeliveryService $delivery,
    ): JsonResponse {
        $this->authorizeAdmin($request);
        $report = $reports->scopedReport($current_team, $report->id);

        return response()->json([
            'emails' => $delivery->usedEmails($current_team, $report),
        ]);
    }

    public function storeRecipient(
        Request $request,
        Team $current_team,
        Report $report,
        ConsolidatedReportService $reports,
        ReportDeliveryService $delivery,
    ): RedirectResponse {
        $this->authorizeAdmin($request);
        $report = $reports->scopedReport($current_team, $report->id);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $recipient = $delivery->addRecipient(
            $current_team,
            $report,
            $validated['email'],
            $validated['name'] ?? null,
            $request->user(),
        );

        $message = "Destinatário {$recipient->email} adicionado com sucesso.";
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back()->with('success', $message);
    }

    public function resendIndividual(
        Request $request,
        Team $current_team,
        Report $report,
        ReportRecipient $recipient,
        ConsolidatedReportService $reports,
        ReportDeliveryService $delivery,
    ): RedirectResponse {
        $this->authorizeAdmin($request);
        $report = $reports->scopedReport($current_team, $report->id);
        $delivery->resendIndividual($current_team, $report, $recipient, $request->user());

        $message = "Reenvio individual para {$recipient->email} enfileirado.";
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back()->with('success', $message);
    }

    public function revoke(
        Request $request,
        Team $current_team,
        Report $report,
        ReportRecipient $recipient,
        ConsolidatedReportService $reports,
        ReportDeliveryService $delivery,
    ): RedirectResponse {
        $this->authorizeAdmin($request);
        $report = $reports->scopedReport($current_team, $report->id);
        $delivery->revoke($current_team, $report, $recipient, $request->user());

        $message = 'Destinatário removido.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back()->with('success', $message);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless((bool) $request->user()?->is_admin, 403);
    }
}
