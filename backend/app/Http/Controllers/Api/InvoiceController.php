<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $invoices = Invoice::query()
            ->whereHas('purchase', static fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('issued_at')
            ->get(['id', 'number', 'status', 'currency', 'amount_ht_cents', 'vat_amount_cents', 'amount_ttc_cents', 'issued_at']);

        return response()->json(['data' => $invoices]);
    }

    public function downloadPdf(Request $request, Invoice $invoice): StreamedResponse
    {
        $this->assertOwner($request, $invoice);
        abort_unless(is_string($invoice->pdf_path) && Storage::disk('local')->exists($invoice->pdf_path), 404);

        return Storage::disk('local')->download($invoice->pdf_path, $invoice->number.'.pdf');
    }

    public function downloadXml(Request $request, Invoice $invoice): StreamedResponse
    {
        $this->assertOwner($request, $invoice);
        abort_unless(is_string($invoice->xml_path) && Storage::disk('local')->exists($invoice->xml_path), 404);

        return Storage::disk('local')->download($invoice->xml_path, $invoice->number.'.xml', [
            'Content-Type' => 'application/xml',
        ]);
    }

    private function assertOwner(Request $request, Invoice $invoice): void
    {
        /** @var User $user */
        $user = $request->user();
        $invoice->loadMissing('purchase');
        if ($invoice->purchase?->user_id !== $user->id) {
            throw new HttpException(403, 'Accès refusé.');
        }
    }
}
