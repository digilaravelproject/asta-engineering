<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ActionMail;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->profileData($request)]);
    }

    public function update(Request $request): JsonResponse
    {
        if ($request->has('phone')) {
            $request->merge(['phone' => preg_replace('/[\s()\-]/', '', (string) $request->input('phone'))]);
        }

        $account = $this->admin($request);
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($account->id)],
            'phone' => ['sometimes', 'required', 'string', 'regex:/^\+?[0-9]{8,15}$/', Rule::unique('users', 'phone')->ignore($account->id)],
            'profile_image' => ['sometimes', 'nullable', 'image', 'max:2048'],
        ]);
        $oldImage = null;

        if ($request->hasFile('profile_image')) {
            $oldImage = $account->profile_image_path;
            $validated['profile_image_path'] = $request->file('profile_image')->store('admin-profile-images', 'public');
        }
        unset($validated['profile_image']);
        if (isset($validated['email'])) {
            $validated['email'] = Str::lower($validated['email']);
        }
        $account->update($validated);

        if ($oldImage) {
            Storage::disk('public')->delete($oldImage);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'data' => $this->profileData($request, $account->refresh()),
        ]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $account = $this->admin($request);
        $validated = $request->validate([
            'push_notifications' => ['sometimes', 'boolean'],
            'biometric_lock' => ['sometimes', 'boolean'],
            'dark_mode' => ['sometimes', 'boolean'],
        ]);

        if ($validated === []) {
            throw ValidationException::withMessages([
                'preferences' => ['At least one preference must be provided.'],
            ]);
        }

        $account->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Preferences updated successfully.',
            'data' => $this->preferencesData($account->refresh()),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        if (! $request->has('password') && $request->has('new_password')) {
            $request->merge([
                'password' => $request->input('new_password'),
                'password_confirmation' => $request->input('new_password_confirmation'),
            ]);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)],
        ]);
        $account = $this->admin($request);

        if (! Hash::check($validated['current_password'], $account->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $account->update(['password' => $validated['password']]);
        $currentToken = $request->attributes->get('api_token');
        $account->apiTokens()->where('id', '!=', $currentToken->id)->delete();

        Mail::to($account->email)->send(new ActionMail(
            'Password Updated Successfully',
            "Hello {$account->name},\n\nYour ASTA Engineering account password was updated successfully. If you did not make this change, contact support immediately.",
        ));

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully. Other login sessions have been revoked.',
        ]);
    }

    private function profileData(Request $request, User|Staff|Customer|null $account = null): array
    {
        $account ??= $request->user();
        $role = $request->attributes->get('account_type');
        $imagePath = $account instanceof Customer ? $account->logo_path : $account->profile_image_path;

        return [
            'id' => $account->id,
            'role' => $role,
            'name' => $account instanceof User ? $account->name : ($account instanceof Staff ? $account->full_name : $account->contact_person_name),
            'email' => $account->email,
            'phone' => $account instanceof User ? $account->phone : $account->mobile_number,
            'profile_image_path' => $imagePath,
            'profile_image_url' => $imagePath ? Storage::disk('public')->url($imagePath) : null,
            'account' => $account,
            'preferences' => $account instanceof User ? [
                'language' => $account->language,
                'push_notifications' => $account->push_notifications,
                'biometric_lock' => $account->biometric_lock,
                'dark_mode' => $account->dark_mode,
            ] : null,
        ];
    }

    private function admin(Request $request): User
    {
        $account = $request->user();
        abort_unless($account instanceof User, 403, 'Only an admin account can perform this action.');

        return $account;
    }

    private function preferencesData(User $user): array
    {
        return [
            'push_notifications' => $user->push_notifications,
            'biometric_lock' => $user->biometric_lock,
            'dark_mode' => $user->dark_mode,
        ];
    }
}
