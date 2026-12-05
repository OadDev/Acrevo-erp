<?php

namespace App\Http\Controllers;

use App\Models\Enquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EnquiryFollowUpController extends Controller
{
    public function store(Request $request, Enquiry $enquiry): RedirectResponse
    {
        abort_unless($enquiry->isVisibleTo($request->user()), 403);

        $data = $request->validate([
            'note' => ['required', 'string'],
            'next_follow_up_date' => ['nullable', 'date'],
        ]);

        $enquiry->followUps()->create($data + [
            'user_id' => $request->user()->id,
            'status' => 'logged',
        ]);

        if (! empty($data['next_follow_up_date'])) {
            $enquiry->update(['follow_up_date' => $data['next_follow_up_date']]);
        }

        if ($enquiry->status === 'new') {
            $enquiry->update(['status' => 'contacted']);
        }

        // Logging the first follow-up moves a New enquiry to Contacted - if
        // this user can't see Contacted enquiries (e.g. Marketing: New
        // only), it has now moved on to the next team.
        if (! $enquiry->isVisibleTo($request->user())) {
            return redirect()->route('enquiries.index')->with('success', "Follow-up logged. {$enquiry->enquiry_no} is now Contacted and has moved to the next team.");
        }

        return back()->with('success', 'Follow-up logged.');
    }
}
