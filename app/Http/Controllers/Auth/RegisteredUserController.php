<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use App\Models\ResearchInformation;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class RegisteredUserController extends Controller
{
    //Display the registration view.
    public function create(): View
    {
        return view('auth.register');
    }
    public function index(Request $request){
            $users = User::all();

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'count' => $users->count(),
                'data' => $users
            ]);
        }

        return view('superadmin.permission-control', compact(('users')));
    }
    /**
     * Handle an incoming registration request.
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validate = $request->validate([
            'user_Fname' => ['required', 'string', 'max:255'],
            'user_Lname' => ['required', 'string', 'max:255'],
            'user_MI' => ['nullable', 'string', 'max:2'], 
            'user_Password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                ],
            'user_Email' => 'required|email|unique:tbl_users,user_Email',
            'user_Access' => ['nullable'],

            'research_CoInvestigator' => ['nullable', 'string', 'max:255'],
            'research_title' => ['required', 'string', 'max:255'],
            'research_college' => ['required', 'string', 'max:255'],
            'research_department' => ['required', 'string', 'max:255'],
            'research_school' => ['nullable', 'string', 'max:255'],
            'research_checkmcu' => ['nullable'],
            'research_Endorsement' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ]);

        DB::beginTransaction();

        try {
            $user = new User();
            $user_Access = $request->input('user_Access', 'Principal Investigator');
            if (empty($user_Access)) {
                $user_Access = 'Principal Investigator';
            }
            $user->user_Access = $user_Access;
            $user->user_ID = $this->generateCustomID($user_Access);
            $user->user_Lname = $validate['user_Lname'];
            $user->user_Fname = $validate['user_Fname'];
            $user->user_MI = $validate['user_MI'] ?? null; // optional: fallback if null
            $user->user_Password = Hash::make($validate['user_Password']);
            $user->user_Email = $validate['user_Email'];
            $user->save();

            event(new Registered($user));
             $folderPath = 'researchFolder/' . $user->user_ID;
            Storage::makeDirectory($folderPath);

            // ✅ Save Research Endorsement file
            $research_Endorsement = null;
            if ($request->hasFile('research_Endorsement')) {
                $file = $request->file('research_Endorsement');
                $filename = $user->user_ID . '_' . time() . '.' . $file->getClientOriginalExtension();
                $path = $file->storeAs($folderPath, $filename, 'public');
                $research_Endorsement = $path;
            }

            // ✅ Create Research Information
            ResearchInformation::create([
                'research_info_ID' => $this->generateResearchInfoID(),
                'user_ID' => $user->user_ID,
                'research_CoInvestigator' => $validate['research_CoInvestigator'] ?? null,
                'research_checkmcu' => $request->has('research_checkmcu') ? 1 : 0,
                'research_title' => $validate['research_title'],
                'research_school' => $validated['research_school'] ?? ($request->has('research_checkmcu') ? null : "Manila Central University"),
                'research_college' => $validate['research_college'],
                'research_department' => $validate['research_department'],
                'research_Endorsement' => $research_Endorsement,
            ]);
            DB::commit();

            return redirect()->route('login')->with('success', 'Registration completed successfully!');
        }
        catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Registration failed: ' . $e->getMessage()]);
        }
    }
    
    /*Handles superadmin controller*/
    public function addUser(Request $request)
    {
        $validate = $request->validate([
        'user_Fname' => ['required', 'string', 'max:255'],
        'user_Lname' => ['required', 'string', 'max:255'],
        'user_MI' => ['nullable', 'string', 'max:2'], 
        'user_Password' => [
            'required',
            'string',
            'min:8',
            'confirmed',
            ],
        'user_Email' => 'required|email|unique:tbl_users,user_Email',
        'user_Access' => ['nullable'],
        ]);

        $user = new User();
        
        $user_Access = $request->input('user_Access', 'Principal Investigator');
        if (empty($user_Access)) {
            $user_Access = 'Principal Investigator';
        }
        $user->user_Access = $user_Access;
        $user->user_ID = $this->generateCustomID($user_Access);
        $user->user_Lname = $validate['user_Lname'];
        $user->user_Fname = $validate['user_Fname'];
        $user->user_MI = $validate['user_MI'] ?? null; // optional: fallback if null
        $user->user_Password = Hash::make($validate['user_Password']);
        $user->user_Email = $validate['user_Email'];
        $user->save();

        if ($request->wantsJson()) {
        return response()->json([
            'status'  => 'success',
            'message' => 'New user added successfully.',
            'data'    => $user
        ], 201);
    }

    return redirect()->route('permission-control')
                     ->with('success', 'New user added successfully.');
    }
    private function generateCustomID(?string $user_Access): string
    {
        $user_Access = $user_Access ?: 'Principal Investigator';

        $prefixMap = [
            'Reviewer' => 'r',
            'IACUC Admin' => 'i',
            'ERB Admin' => 'e',
            'Superadmin' => 's',
            'Principal Investigator' => 'p'
        ];

        $prefix = $prefixMap[$user_Access] ?? 'x';

        $latest = User::where('user_Access', $user_Access)
            ->where('user_ID', 'like', $prefix . '%')
            ->orderByDesc('user_ID')
            ->first();

        if (!$latest) {
            return $prefix . '000001';
        }

    // ✅ use user_ID instead of user_Access
        $number = (int) substr($latest->user_ID, 1);
        $next = $number + 1;

        return $prefix . str_pad($next, 6, '0', STR_PAD_LEFT);
    }
    private function generateResearchInfoID()
    {
        // Get the latest research_info_ID
        $lastRecord = ResearchInformation::orderBy('research_info_ID', 'desc')->first();

        if (!$lastRecord) {
            // If no record exists, start at 00001
            $nextNumber = 1;
        } else {
            // Extract the numeric part (after RES-)
            $lastNumber = (int) str_replace('RES-', '', $lastRecord->research_info_ID);
            $nextNumber = $lastNumber + 1;
        }

        // Format with leading zeros (5 digits)
        return 'RES-' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
    }
}
