<?php

namespace App\Http\Controllers;

use App\Http\Requests\SiteVisitRequest;
use App\Models\Enquiry;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiteVisitController extends Controller
{
    public function index(Request $request): View
    {
        $siteVisits = SiteVisit::query()
            ->with(['enquiry.client', 'assignedTo'])
            ->when($request->get('status'), fn ($q, $status) => $q->where('status', $status))
            ->orderBy('scheduled_at')
            ->paginate(15)
            ->withQueryString();

        return view('site-visits.index', compact('siteVisits'));
    }

    public function create(Request $request): View
    {
        $enquiry = Enquiry::findOrFail($request->get('enquiry_id'));
        $salesUsers = User::permission('site_visits.view')->get();

        return view('site-visits.create', compact('enquiry', 'salesUsers'));
    }

    public function store(SiteVisitRequest $request): RedirectResponse
    {
        $siteVisit = SiteVisit::create($request->validated() + ['created_by' => $request->user()->id]);
        $siteVisit->enquiry->update(['status' => 'site_visit_scheduled']);

        // Status-wise enquiry visibility: if this user doesn't see Site
        // Visit Scheduled enquiries, don't send them to a page they'd be
        // refused.
        if (! $siteVisit->enquiry->isVisibleTo($request->user())) {
            return redirect()->route('site-visits.index')->with('success', 'Site visit scheduled.');
        }

        return redirect()->route('enquiries.show', $siteVisit->enquiry)->with('success', 'Site visit scheduled.');
    }

    public function edit(SiteVisit $siteVisit): View
    {
        $enquiry = $siteVisit->enquiry;

        abort_if($enquiry === null, 404, 'This site visit\'s enquiry has been deleted and can no longer be edited.');

        $salesUsers = User::permission('site_visits.view')->get();

        return view('site-visits.edit', compact('siteVisit', 'enquiry', 'salesUsers'));
    }

    public function update(SiteVisitRequest $request, SiteVisit $siteVisit): RedirectResponse
    {
        $siteVisit->update($request->validated());

        return redirect()->route('site-visits.index')->with('success', 'Site visit updated.');
    }

    public function complete(Request $request, SiteVisit $siteVisit): RedirectResponse
    {
        $data = $request->validate([
            'notes' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
        ]);

        $siteVisit->update($data + ['status' => 'completed', 'visited_at' => now()]);

        return back()->with('success', 'Site visit marked complete.');
    }

    public function destroy(SiteVisit $siteVisit): RedirectResponse
    {
        $this->authorizeAnyPermission('site_visits.delete');

        $siteVisit->delete();

        return redirect()->route('site-visits.index')->with('success', 'Site visit removed.');
    }
}
