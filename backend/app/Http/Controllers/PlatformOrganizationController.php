<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Services\CredentialDeliveryService;
use App\Services\PlatformOrganizationDirectory;
use App\Services\SubscriptionCoverageReport;
use App\Services\SubscriptionService;
use App\Support\FeatureModules;
use App\Support\SubscriptionTierDefaults;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-044 #2. Every method here runs behind /api/platform/*'s
 * `platform_admin` middleware only — never mounted under /api/leader/* or
 * bare /api/*, so a leader/agent session can never reach this class.
 *
 * `Organization` itself never uses BelongsToOrganization/OrganizationScope
 * (it IS the tenant boundary, not a tenant-owned row), so listing every
 * organization needs no scope bypass here. A future platform route that
 * reaches into an org-scoped model (e.g. that org's users/knowledge/roleplay
 * data) would need the explicit ::withoutGlobalScope(OrganizationScope::class)
 * pattern ADR-044 #2 describes — none of that exists yet.
 */
class PlatformOrganizationController extends Controller
{
    public function __construct(
        private readonly CredentialDeliveryService $credentialDelivery,
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function index(Request $request, PlatformOrganizationDirectory $directory)
    {
        // An older frontend has no directory flag; an older backend ignores it.
        if (! $request->has('directory')) {
            return response()->json($directory->legacy());
        }

        $input = $request->validate([
            'directory' => ['required', 'in:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'coverage' => ['nullable', Rule::in([...SubscriptionCoverageReport::STATUSES, 'unavailable'])],
            'sort' => ['nullable', Rule::in(PlatformOrganizationDirectory::SORT_FIELDS)],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'between:1,1000000'],
            'per_page' => ['nullable', 'integer', Rule::in(PlatformOrganizationDirectory::PAGE_SIZES)],
        ]);

        return response()->json($directory->page(
            trim($input['search'] ?? ''),
            $input['coverage'] ?? null,
            $input['sort'] ?? 'name',
            $input['direction'] ?? 'asc',
            (int) ($input['page'] ?? 1),
            (int) ($input['per_page'] ?? 10),
        ));
    }

    // Frontend org-detail page (payment history + record-payment +
    // suspend/reactivate all on one screen) — added alongside that build,
    // index() alone forced re-fetching the whole list to find one row.
    public function show(Organization $organization)
    {
        return response()->json(['organization' => $organization]);
    }

    /**
     * docs/adr.md ADR-044 #12/#13/#19/#21, ADR-065 #1/#2/#10/#11 — creates
     * the org AND its first leader account together (this panel is the only
     * way an org comes into existence at all, there's no self-serve
     * signup). Two billing modes, discriminated by `billing_mode`
     * (absent/trial = legacy trial path, unchanged; paid = "Bayar Terus"):
     *
     * - trial: starts on Tier 2 numbers (fixed, ADR-044 #21), 7/14-day
     *   window, no SubscriptionPayment row.
     * - paid: sets the org's tier + quota + subscription_status='active' and
     *   records the SubscriptionPayment row in the SAME action (ADR-065 #10,
     *   not two separate steps). Receipt stays optional — admin can proceed
     *   without it and upload later via the org detail page (ADR-065 #11).
     *   The tier+quota+status application is delegated to the same
     *   SubscriptionService the standalone record-payment flow uses, not
     *   re-implemented here.
     *
     * Credential delivery (generate + email + force-change-on-first-login)
     * goes through the shared CredentialDeliveryService both branches —
     * not a password the platform admin types on the org's behalf.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'alpha_dash', 'max:255', 'unique:organizations,code'],
            'vertical' => ['nullable', 'string', 'max:255'],
            'leader_name' => ['required', 'string', 'max:255'],
            'leader_email' => ['required', 'email', 'unique:users,email'],
            'billing_mode' => ['sometimes', 'in:trial,paid'],
        ]);

        $billingMode = $data['billing_mode'] ?? 'trial';
        $paid = [];

        if ($billingMode === 'paid') {
            $paid = $request->validate([
                'period_start' => ['required', 'date'],
                'period_end' => ['required', 'date', 'after_or_equal:period_start'],
                'amount' => ['nullable', 'numeric', 'min:0'],
                'receipt_path' => ['nullable', 'string', 'starts_with:receipts/'],
                'tier_at_payment' => ['required', 'in:1,2,3,custom'],
            ]);
        } else {
            $data['trial_duration_days'] = $request->validate([
                'trial_duration_days' => ['required', 'integer', 'in:7,14'],
            ])['trial_duration_days'];
        }

        // Org + leader + (paid) payment record all commit or all roll back —
        // a failed receipt check must not leave a half-provisioned org.
        [$organization, $leader, $temporaryPassword] = DB::transaction(function () use ($request, $data, $billingMode, $paid) {
            $organization = Organization::create([
                'name' => $data['name'],
                'code' => $data['code'],
                'display_name' => $data['name'],
                'vertical' => $data['vertical'] ?? 'insurance',
                'status' => 'active',
            ]);

            $leader = User::create([
                'organization_id' => $organization->id,
                'name' => $data['leader_name'],
                'email' => $data['leader_email'],
                'password' => Str::random(32), // overwritten below by issueTemporaryPassword(); users.password is NOT NULL
                'role' => 'leader',
                'status' => 'active',
            ]);

            if ($billingMode === 'paid') {
                $this->subscriptions->recordPayment($organization, $paid, $request->user()->id);
            } else {
                $organization->update([
                    'tier' => '2',
                    'subscription_status' => 'trial',
                    'trial_ends_at' => now()->addDays($data['trial_duration_days']),
                    ...SubscriptionTierDefaults::quotaFor('2'),
                ]);
            }

            $temporaryPassword = $this->credentialDelivery->issueTemporaryPassword($leader);

            return [$organization, $leader, $temporaryPassword];
        });

        return response()->json([
            'organization' => $organization,
            'leader' => $leader,
            'temporary_password' => $temporaryPassword,
        ], 201);
    }

    // docs/adr.md ADR-044 #6/#8 — independent of subscription_status; a
    // platform admin can suspend for any reason, not only non-payment.
    public function suspend(Request $request, Organization $organization)
    {
        $organization = $this->subscriptions->setManualAccess($organization, false, $request->user()->id);

        return response()->json(['organization' => $organization]);
    }

    public function reactivate(Request $request, Organization $organization)
    {
        $organization = $this->subscriptions->setManualAccess($organization, true, $request->user()->id);

        return response()->json(['organization' => $organization]);
    }

    /**
     * docs/adr.md ADR-045 #1 — the one actual-assign call site; the
     * Sharing Groups page (PlatformSharingGroupController) only manages the
     * group entity itself (create/rename/delete/roster-view), never assigns
     * an org to one directly.
     */
    public function assignSharingGroup(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'knowledge_sharing_group_id' => ['nullable', 'integer', 'exists:knowledge_sharing_groups,id'],
        ]);

        $organization->update(['knowledge_sharing_group_id' => $data['knowledge_sharing_group_id'] ?? null]);

        return response()->json(['organization' => $organization]);
    }

    /**
     * docs/adr.md ADR-046 #1/#7 — org-specific custom feature toggle (e.g.
     * JW Agency's calculator suite), replaces the whole array each call.
     */
    public function assignModules(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'enabled_modules' => ['array'],
            'enabled_modules.*' => ['string', 'in:'.implode(',', FeatureModules::keys())],
        ]);

        $organization->update(['enabled_modules' => $data['enabled_modules'] ?? []]);

        return response()->json(['organization' => $organization]);
    }
}
