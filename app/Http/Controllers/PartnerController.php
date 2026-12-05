<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Models\Specialization;
use App\Services\PartnerAccess;
use App\Services\UserCreationService;
use Illuminate\Http\Request;

class PartnerController extends Controller
{
    public function index()
    {
        // Get partners with proper firm scope filtering
        $user = auth()->user();

        if ($user->hasRole('Super Administrator')) {
            // Super Admin can see all partners or filter by session firm
            if (session('current_firm_id')) {
                $partners = Partner::forFirm(session('current_firm_id'))
                    ->with('user')
                    ->orderBy('created_at', 'desc')
                    ->get();
            } else {
                $partners = Partner::withoutFirmScope()
                    ->with('user')
                    ->orderBy('created_at', 'desc')
                    ->get();
            }
        } else {
            // Regular users see only their firm's partners (HasFirmScope trait handles this)
            $partners = Partner::with('user')
                ->orderBy('created_at', 'desc')
                ->get();
        }

        return view('partner', compact('partners'));
    }

    public function create()
    {
        // Get specializations with firm scope filtering
        $user = auth()->user();

        if ($user->hasRole('Super Administrator')) {
            // Super Admin can see all specializations or filter by session firm
            if (session('current_firm_id')) {
                $specializations = Specialization::forFirm(session('current_firm_id'))
                    ->where('status', 'active')
                    ->orderBy('specialist_name')
                    ->get();
            } else {
                $specializations = Specialization::withoutFirmScope()
                    ->where('status', 'active')
                    ->orderBy('specialist_name')
                    ->get();
            }
        } else {
            // Regular users see only their firm's specializations (HasFirmScope trait handles this)
            $specializations = Specialization::where('status', 'active')
                ->orderBy('specialist_name')
                ->get();
        }

        return view('partner-create', compact('specializations'));
    }

    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'firm_name' => 'required|string|max:255',
                'address' => 'required|string',
                'contact_no' => 'required|string|max:50',
                'email' => 'nullable|email|max:255',
                'incharge_name' => 'required|string|max:255',
                'incharge_contact' => 'required|string|max:50',
                'incharge_email' => 'nullable|email|max:255',
                'status' => 'required|in:active,inactive,suspended',
                'specialization' => 'nullable|string|max:100',
                'years_of_experience' => 'nullable|integer|min:0|max:80',
                'bar_council_number' => 'nullable|string|max:50',
                'registration_date' => 'nullable|date',
                'notes' => 'nullable|string',
            ]);

            // Auto-create user account
            $userResult = UserCreationService::createUserForPartner($data);
            $data['user_id'] = $userResult['user']->id;

            $partner = Partner::create($data);

            // Log partner creation
            activity()
                ->performedOn($partner)
                ->causedBy(auth()->user())
                ->withProperties([
                    'ip' => request()->ip(),
                    'firm_name' => $partner->firm_name,
                    'incharge_name' => $partner->incharge_name,
                    'email' => $partner->email
                ])
                ->log("Partner {$partner->firm_name} created");

            // No password is generated or shown: the partner sets one from an emailed link.
            $message = 'Partner created successfully. Username: ' . $userResult['username'] . '.';
            try {
                $partner->setRelation('user', $userResult['user']);
                app(PartnerAccess::class)->sendInvite($partner);
                $message .= ' A link to set their password has been sent to ' . $userResult['user']->email . '.';
            } catch (\RuntimeException $e) {
                $message .= ' ' . $e->getMessage();
            }

            // Force redirect with JavaScript as backup
            $html = '
            <!DOCTYPE html>
            <html>
            <head>
                <title>Partner Created Successfully</title>
                <meta http-equiv="refresh" content="0;url=/partner">
            </head>
            <body>
                <script>
                    alert(' . json_encode($message, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');
                    window.location.href = "/partner";
                </script>
                <p>Partner created successfully! <a href="/partner">Click here if not redirected automatically.</a></p>
            </body>
            </html>';
            
            return response($html);
        } catch (\Exception $e) {
            \Log::error('Partner creation error: ' . $e->getMessage());
            return back()->withInput()->withErrors(['error' => 'Failed to create partner: ' . $e->getMessage()]);
        }
    }

    public function show($id)
    {
        // Find partner with firm scope validation
        $user = auth()->user();
        $currentFirmId = session('current_firm_id');

        if ($user->hasRole('Super Administrator') && $currentFirmId) {
            // Super Admin with firm context - respect firm scope
            $partner = Partner::forFirm($currentFirmId)
                ->with('user')
                ->findOrFail($id);
        } elseif ($user->hasRole('Super Administrator') && !$currentFirmId) {
            // Super Admin without firm context - can access any partner (for system management)
            $partner = Partner::withoutFirmScope()
                ->with('user')
                ->findOrFail($id);
        } else {
            // Regular users can only access partners from their firm (HasFirmScope trait handles this)
            $partner = Partner::with('user')->findOrFail($id);
        }

        return view('partner-show', compact('partner'));
    }

    public function edit($id)
    {
        // Find partner with firm scope validation
        $user = auth()->user();

        if ($user->hasRole('Super Administrator')) {
            // Super Admin can edit any partner
            $partner = Partner::withoutFirmScope()
                ->with('user')
                ->findOrFail($id);
            // Get all specializations for Super Admin
            if (session('current_firm_id')) {
                $specializations = Specialization::forFirm(session('current_firm_id'))
                    ->where('status', 'active')
                    ->orderBy('specialist_name')
                    ->get();
            } else {
                $specializations = Specialization::withoutFirmScope()
                    ->where('status', 'active')
                    ->orderBy('specialist_name')
                    ->get();
            }
        } else {
            // Regular users can only edit partners from their firm (HasFirmScope trait handles this)
            $partner = Partner::with('user')->findOrFail($id);
            $specializations = Specialization::where('status', 'active')
                ->orderBy('specialist_name')
                ->get();
        }

        return view('partner-edit', compact('partner', 'specializations'));
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'firm_name' => 'required|string|max:255',
            'address' => 'required|string',
            'contact_no' => 'required|string|max:50',
            'email' => 'nullable|email|max:255',
            'incharge_name' => 'required|string|max:255',
            'incharge_contact' => 'required|string|max:50',
            'incharge_email' => 'nullable|email|max:255',
            'status' => 'required|in:active,inactive,suspended',
            'specialization' => 'nullable|string|max:100',
            'years_of_experience' => 'nullable|integer|min:0|max:80',
            'bar_council_number' => 'nullable|string|max:50',
            'registration_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $partner = Partner::findOrFail($id);
        $partner->update($data);

        // Log partner update
        activity()
            ->performedOn($partner)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'firm_name' => $partner->firm_name,
                'incharge_name' => $partner->incharge_name,
                'email' => $partner->email
            ])
            ->log("Partner {$partner->firm_name} updated");

        return redirect()->route('partner.show', $partner->id)->with('success', 'Partner updated successfully');
    }

    public function destroy($id)
    {
        // Find partner with firm scope validation
        $user = auth()->user();

        if ($user->hasRole('Super Administrator')) {
            // Super Admin can delete any partner
            $partner = Partner::withoutFirmScope()->findOrFail($id);
        } else {
            // Regular users can only delete partners from their firm (HasFirmScope trait handles this)
            $partner = Partner::findOrFail($id);
        }

        // Log partner deletion before deleting
        activity()
            ->performedOn($partner)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'firm_name' => $partner->firm_name,
                'incharge_name' => $partner->incharge_name,
                'email' => $partner->email,
                'firm_id' => $partner->firm_id
            ])
            ->log("Partner {$partner->firm_name} deleted");

        $partner->delete();
        return redirect()->route('partner.index')->with('success', 'Partner deleted successfully');
    }

    /** Email the partner's login a (new) link to set its password. */
    public function sendAccessLink($id)
    {
        $partner = auth()->user()->hasRole('Super Administrator')
            ? Partner::withoutFirmScope()->with('user')->findOrFail($id)
            : Partner::with('user')->findOrFail($id); // HasFirmScope limits this to the user's firm

        try {
            app(PartnerAccess::class)->sendInvite($partner);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        activity()
            ->performedOn($partner)
            ->causedBy(auth()->user())
            ->withProperties(['ip' => request()->ip()])
            ->log("Set-password link sent to partner {$partner->firm_name}");

        return redirect()->back()->with('success', 'A link to set the password has been sent to ' . $partner->user->email . '.');
    }

    public function toggleBan($id)
    {
        // Find partner with firm scope validation
        $user = auth()->user();

        if ($user->hasRole('Super Administrator')) {
            // Super Admin can toggle ban for any partner
            $partner = Partner::withoutFirmScope()->findOrFail($id);
        } else {
            // Regular users can only toggle ban for partners from their firm (HasFirmScope trait handles this)
            $partner = Partner::findOrFail($id);
        }

        $partner->is_banned = !$partner->is_banned;
        $partner->save();

        // Log the action
        activity()
            ->performedOn($partner)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'firm_name' => $partner->firm_name,
                'action' => $partner->is_banned ? 'banned' : 'unbanned',
                'firm_id' => $partner->firm_id
            ])
            ->log("Partner {$partner->firm_name} " . ($partner->is_banned ? 'banned' : 'unbanned'));

        return redirect()->back()->with('success', $partner->is_banned ? 'Partner banned' : 'Partner unbanned');
    }
} 