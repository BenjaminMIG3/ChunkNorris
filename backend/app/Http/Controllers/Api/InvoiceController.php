<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['issued', 'paid', 'credited', 'cancelled'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $query = Invoice::query()
            ->with([
                'purchase:id,user_id,product_id,credits_granted,status',
                'purchase.product:id,name,code,credits',
                'payment:id,provider,status',
                'lines:id,invoice_id,label',
            ])
            ->whereHas('purchase', static fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('issued_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['q'])) {
            $needle = '%'.$filters['q'].'%';
            $query->where(function ($q) use ($needle): void {
                $q->where('number', 'like', $needle)
                    ->orWhere('payment_method_label', 'like', $needle)
                    ->orWhereHas('lines', static fn ($line) => $line->where('label', 'like', $needle))
                    ->orWhereHas('purchase.product', static fn ($p) => $p->where('name', 'like', $needle));
            });
        }

        $invoices = $query
            ->get()
            ->map(static function (Invoice $invoice): array {
                $product = $invoice->purchase?->product;
                $lineLabel = $invoice->lines->sortBy('id')->first()?->label;
                $label = $lineLabel
                    ?: ($product?->name)
                    ?: 'Achat de crédits';

                $credits = (int) ($invoice->purchase?->credits_granted ?? $product?->credits ?? 0);
                $method = (string) ($invoice->payment_method_label ?: 'Paiement');
                $provider = (string) ($invoice->payment?->provider ?? '');

                return [
                    'id' => $invoice->id,
                    'number' => $invoice->number,
                    'status' => $invoice->status,
                    'status_label' => match ((string) $invoice->status) {
                        'issued' => 'Émise',
                        'paid' => 'Payée',
                        'credited' => 'Avoir / remboursée',
                        'cancelled' => 'Annulée',
                        default => (string) $invoice->status,
                    },
                    'label' => $label,
                    'description' => $credits > 0
                        ? $label.' · '.$credits.' crédit'.($credits > 1 ? 's' : '').' · '.$method
                        : $label.' · '.$method,
                    'credits' => $credits,
                    'payment_method_label' => $method,
                    'payment_provider' => $provider,
                    'currency' => $invoice->currency,
                    'amount_ht_cents' => $invoice->amount_ht_cents,
                    'vat_amount_cents' => $invoice->vat_amount_cents,
                    'amount_ttc_cents' => $invoice->amount_ttc_cents,
                    'issued_at' => $invoice->issued_at,
                ];
            })
            ->values();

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
