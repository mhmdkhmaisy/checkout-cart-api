<?php

namespace App\Http\Controllers;

use App\Models\Vote;
use App\Models\VoteSite;
use Illuminate\Http\Request;
use Carbon\Carbon;

class VoteController extends Controller
{
    /** Hours a confirmed vote (callback received) locks the site for that player. */
    private const COOLDOWN_HOURS = 12;

    /** Hours an unconfirmed vote's uid is reused when the player clicks Vote again. */
    private const PENDING_REUSE_HOURS = 12;

    /** Minutes after a click during which the site shows "waiting for confirmation". */
    private const PENDING_DISPLAY_MINUTES = 15;

    /** The player's latest vote on this site that the toplist confirmed within the cooldown. */
    private function confirmedVote(string $username, int $siteId, ?int $exceptId = null): ?Vote
    {
        return Vote::where('username', $username)
            ->where('site_id', $siteId)
            ->whereNotNull('callback_date')
            ->where('callback_date', '>=', Carbon::now()->subHours(self::COOLDOWN_HOURS))
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->orderBy('callback_date', 'desc')
            ->first();
    }

    /** The player's latest vote on this site that is still waiting for the toplist's callback. */
    private function pendingVote(string $username, int $siteId): ?Vote
    {
        return Vote::where('username', $username)
            ->where('site_id', $siteId)
            ->whereNull('callback_date')
            ->where('started', '>=', Carbon::now()->subHours(self::PENDING_REUSE_HOURS))
            ->orderBy('started', 'desc')
            ->first();
    }

    private function nextVoteTime(Vote $confirmed): Carbon
    {
        return Carbon::parse($confirmed->callback_date)->addHours(self::COOLDOWN_HOURS);
    }

    public function index()
    {
        $sites = VoteSite::where('active', true)->withCount([
            'votes',
            'votes as today_votes_count' => function($query) {
                $query->whereNotNull('callback_date')
                      ->whereDate('callback_date', Carbon::today());
            }
        ])->get();

        // Confirmed votes in the cooldown, for cooldown checking (a click alone does not count)
        $userVotes = [];
        if (session('vote_username')) {
            $userVotes = Vote::where('username', session('vote_username'))
                ->whereNotNull('callback_date')
                ->where('callback_date', '>=', Carbon::now()->subHours(self::COOLDOWN_HOURS))
                ->pluck('callback_date', 'site_id')
                ->toArray();
        }

        return view('vote.index', compact('sites', 'userVotes'));
    }

    public function setUsername(Request $request)
    {
        $request->validate([
            'username' => 'required|string|min:1|max:50|regex:/^[A-Za-z0-9_ ]+$/'
        ]);

        $username = $request->username;

        // Store username in session
        session(['vote_username' => $username]);

        return response()->json([
            'success' => true,
            'message' => 'Username saved successfully!'
        ]);
    }

    public function vote(Request $request, VoteSite $site)
    {
        $request->validate([
            'username' => 'required|string|min:1|max:50|regex:/^[A-Za-z0-9_ ]+$/'
        ]);

        $username = $request->username;

        // Only a vote the toplist confirmed starts the cooldown; a click that went nowhere does not
        $confirmed = $this->confirmedVote($username, $site->id);

        if ($confirmed) {
            return response()->json([
                'success' => false,
                'message' => "You can vote again " . $this->nextVoteTime($confirmed)->diffForHumans()
            ]);
        }

        // Clicking again while a vote is still unconfirmed sends the player back with the same uid,
        // so a late callback from the first tab still counts and no extra rows pile up
        $vote = $this->pendingVote($username, $site->id);

        if ($vote) {
            $vote->update(['started' => Carbon::now(), 'ip_address' => $request->ip()]);
        } else {
            $vote = Vote::create([
                'username' => $username,
                'site_id' => $site->id,
                'ip_address' => $request->ip(),
                'started' => Carbon::now(),
                'uid' => uniqid()
            ]);
        }

        // Store username in session for persistence
        session(['vote_username' => $username]);

        // Generate vote URL
        $voteUrl = str_replace(
            ['{sid}', '{incentive}'],
            [$site->site_id, $vote->uid],
            $site->url
        );

        return response()->json([
            'success' => true,
            'vote_url' => $voteUrl
        ]);
    }

    public function callback(Request $request)
    {
        // Handle vote callbacks from different voting sites
        // Each toplist sends the incentive (uid) with different parameter names:
        
        $uid = null;
        
        // TopG sends: p_resp and ip
        if ($request->has('p_resp')) {
            $uid = $request->get('p_resp');
        }
        // Top100Arena sends: postback
        elseif ($request->has('postback')) {
            $uid = $request->get('postback');
        }
        // Rulocus (Runelocus) sends: callback, ip, and secret
        elseif ($request->has('callback')) {
            $uid = $request->get('callback');
        }
        // RSPS-List (rsps-list.com, by POST) & Arena-Top100 send: userid, voted, userip, reset, and secret
        elseif ($request->has('userid')) {
            $uid = $request->get('userid');
        }
        // Arena-Top100 also supports: id parameter
        elseif ($request->has('id')) {
            $uid = $request->get('id');
        }
        // RSPS100 sends: user (only on valid votes)
        elseif ($request->has('user')) {
            $uid = $request->get('user');
        }
        // Fallback to legacy parameter names
        elseif ($request->has('incentive')) {
            $uid = $request->get('incentive');
        }
        elseif ($request->has('uid')) {
            $uid = $request->get('uid');
        }
        
        // TopG (p_resp) and RuneLocus (callback) are left alone: the Arena-Top100 / RSPS-List
        // secrets are not theirs, so setting one of those must not reject their callbacks.
        $secretChecked = !$request->has('p_resp') && !$request->has('callback');

        // Validate the secret if one was sent (Arena-Top100, RSPS-List), before anything else
        if ($secretChecked && $request->has('secret') && !$this->validVoteSecret((string) $request->get('secret'))) {
            return response('Invalid secret', 403);
        }

        if (!$uid) {
            return response('Missing uid parameter', 400);
        }

        $vote = Vote::where('uid', $uid)->first();

        if (!$vote) {
            return response('Vote not found', 404);
        }

        if ($vote->callback_date) {
            return response('Vote already processed', 200);
        }

        // For Arena-Top100 & RSPS-List: check if the vote was successful (voted=1)
        if ($request->has('voted') && $request->get('voted') != '1') {
            return response('Vote not successful', 400);
        }

        // One credited vote per player and site per cooldown, even if an older uid calls back late
        if ($this->confirmedVote($vote->username, $vote->site_id, $vote->id)) {
            return response('Already voted on this site recently', 200);
        }

        // Mark vote as completed
        $vote->update([
            'callback_date' => Carbon::now()
        ]);

        // Here you would typically give rewards to the player
        // Example: GameRewardService::giveVoteReward($vote->username);

        return response('OK', 200);
    }

    /**
     * A callback secret is valid when it matches one of the configured toplist secrets.
     * "TEST" and an unconfigured setup still pass, as before.
     */
    private function validVoteSecret(string $secret): bool
    {
        if ($secret === 'TEST') {
            return true;
        }

        $configured = array_filter([
            config('services.vote.arena_top100_secret'),
            config('services.vote.rsps_list_secret'),
        ]);

        if (!$configured) {
            return true;
        }

        foreach ($configured as $expected) {
            if (hash_equals((string) $expected, $secret)) {
                return true;
            }
        }

        return false;
    }

    public function stats()
    {
        $stats = [
            'total_votes' => Vote::whereNotNull('callback_date')->count(),
            'today_votes' => Vote::whereNotNull('callback_date')->whereDate('callback_date', today())->count(),
            'week_votes' => Vote::whereNotNull('callback_date')->whereBetween('callback_date', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'this_month' => Vote::whereNotNull('callback_date')->whereMonth('callback_date', now()->month)->count(),
            'active_sites' => VoteSite::where('active', true)->count(),
        ];

        // Get all sites for the stats view
        $sites = VoteSite::withCount([
            'votes as total_votes',
            'votes as completed_votes' => function($query) {
                $query->whereNotNull('callback_date');
            },
            'votes as today_votes' => function($query) {
                $query->whereNotNull('callback_date')->whereDate('callback_date', today());
            }
        ])->get();

        $siteStats = $sites; // Alias for compatibility

        $topVoters = Vote::whereNotNull('callback_date')
            ->selectRaw('username, COUNT(*) as vote_count')
            ->whereMonth('callback_date', now()->month)
            ->groupBy('username')
            ->orderBy('vote_count', 'desc')
            ->take(10)
            ->get();

        $recentVotes = Vote::whereNotNull('callback_date')
            ->with('site')
            ->orderBy('callback_date', 'desc')
            ->take(10)
            ->get();

        return view('vote.stats', compact('stats', 'sites', 'siteStats', 'topVoters', 'recentVotes'));
    }

    public function getUserVotes(Request $request)
    {
        $username = $request->get('username');
        
        if (!$username) {
            return response()->json([]);
        }

        $sites = VoteSite::where('active', true)->get();
        $result = [];

        foreach ($sites as $site) {
            $canVote = true;
            $timeRemaining = null;
            $pending = false;

            $confirmed = $this->confirmedVote($username, $site->id);

            if ($confirmed) {
                $canVote = false;
                $timeRemaining = $this->nextVoteTime($confirmed)->diffForHumans();
            } else {
                // Clicked recently but the toplist has not confirmed yet: still allowed to vote (again)
                $waiting = $this->pendingVote($username, $site->id);
                $pending = $waiting
                    && Carbon::parse($waiting->started)->gt(Carbon::now()->subMinutes(self::PENDING_DISPLAY_MINUTES));
            }

            $result[] = [
                'site' => $site,
                'can_vote' => $canVote,
                'time_remaining' => $timeRemaining,
                'pending' => $pending,
            ];
        }

        return response()->json($result);
    }
}