<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\DeliveryChallan;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProformaInvoice;
use App\Models\Site;
use App\Models\TaxInvoice;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Admin clean-up for a site that can't be removed because work orders are
 * still filed under it (e.g. a test or duplicate WO that was never
 * completed or cancelled). It shows exactly what is blocking, then removes
 * the site's work orders, the site and - if nothing else of theirs is
 * left - the client with their enquiries and quotations, in one go.
 *
 * Everything is removed the same way the individual Remove buttons do it
 * (work orders, enquiries, quotations and clients are soft-deleted; their
 * active team/sub-contractor assignments are closed so nothing points at a
 * missing work order). Finance records (invoices, payments, challans) are
 * never removed here: a client with any of them is kept.
 */
class SiteRemovalController extends Controller
{
    public function show(Site $site): View
    {
        $this->authorizeAdminOnly();

        return view('sites.removal', $this->plan($site));
    }

    public function destroy(Request $request, Site $site): RedirectResponse
    {
        $this->authorizeAdminOnly();

        $request->validate([
            'confirm_site_no' => ['required', 'string', 'in:'.$site->site_no],
            'remove_client' => ['nullable', 'boolean'],
        ], [
            'confirm_site_no.in' => 'Type the site ID exactly ('.$site->site_no.') to confirm.',
        ]);

        $plan = $this->plan($site);
        $removeClient = $request->boolean('remove_client');
        abort_if($removeClient && ! $plan['clientRemovable'], 422, 'The client can\'t be removed: '.implode(' ', $plan['clientBlockers']));

        $client = $site->client;

        DB::transaction(function () use ($site, $plan, $removeClient, $client) {
            foreach ($plan['workOrders'] as $workOrder) {
                $this->removeWorkOrder($workOrder);
            }

            $site->delete();

            if ($removeClient && $client) {
                foreach ($plan['quotations'] as $quotation) {
                    $quotation->delete();
                }
                foreach ($plan['enquiries'] as $enquiry) {
                    $enquiry->delete();
                }
                $client->delete();
            }
        });

        $message = "Site {$site->site_no} removed".
            ($plan['workOrders']->isNotEmpty() ? ' along with '.$plan['workOrders']->count().' work order(s)' : '').
            ($removeClient && $client ? ", and client {$client->name} removed." : '.');

        return redirect()->route($removeClient ? 'clients.index' : 'sites.index')->with('success', $message);
    }

    /**
     * Same steps as WorkOrderController@destroy: close open team and
     * sub-contractor assignments first, or those teams can never be
     * removed later.
     */
    private function removeWorkOrder(WorkOrder $workOrder): void
    {
        $workOrder->executiveTeams()->whereNull('unassigned_at')->update(['unassigned_at' => now()]);
        $workOrder->subContractors()->whereNull('unassigned_at')->update(['unassigned_at' => now()]);
        $workOrder->delete();
    }

    /**
     * @return array{site: Site, client: ?Client, workOrders: Collection, otherSites: Collection, quotations: Collection, enquiries: Collection, clientBlockers: array<int,string>, clientRemovable: bool}
     */
    private function plan(Site $site): array
    {
        $site->load('client');
        $client = $site->client;

        $workOrders = $site->workOrders()
            ->with(['statusLogs' => fn ($q) => $q->latest('changed_at')->limit(1)])
            ->orderBy('created_at')
            ->get();

        $otherSites = collect();
        $quotations = collect();
        $enquiries = collect();
        $blockers = [];

        if ($client) {
            $otherSites = $client->sites()->whereKeyNot($site->getKey())->get();
            if ($otherSites->isNotEmpty()) {
                $blockers[] = 'they have '.$otherSites->count().' other site(s) ('.$otherSites->pluck('site_no')->join(', ').').';
            }

            $otherWorkOrders = $client->workOrders()->whereNotIn('id', $workOrders->pluck('id'))->count();
            if ($otherWorkOrders > 0) {
                $blockers[] = "they have {$otherWorkOrders} work order(s) not filed under this site.";
            }

            $finance = collect([
                'invoice' => Invoice::where('client_id', $client->id)->count(),
                'proforma invoice' => ProformaInvoice::where('client_id', $client->id)->count(),
                'tax invoice' => TaxInvoice::where('client_id', $client->id)->count(),
                'delivery challan' => DeliveryChallan::where('client_id', $client->id)->count(),
                'payment' => Payment::where('client_id', $client->id)->count(),
            ])->filter();
            if ($finance->isNotEmpty()) {
                $blockers[] = 'they have finance records ('.$finance->map(fn ($n, $label) => "{$n} {$label}".($n === 1 ? '' : 's'))->join(', ').'), which are kept for the accounts.';
            }

            $quotations = $client->quotations()->get();
            $enquiries = $client->enquiries()->get();
        }

        return [
            'site' => $site,
            'client' => $client,
            'workOrders' => $workOrders,
            'otherSites' => $otherSites,
            'quotations' => $quotations,
            'enquiries' => $enquiries,
            'clientBlockers' => $blockers,
            'clientRemovable' => $client !== null && $blockers === [],
        ];
    }
}
