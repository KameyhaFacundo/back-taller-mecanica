<?php

namespace App\Http\Controllers;

use App\Models\Taller;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre_taller' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $slugBase = Str::slug($data['nombre_taller']) ?: 'taller';
        $slug = $slugBase;
        $suffix = 1;
        while (Taller::where('slug', $slug)->exists()) {
            $suffix++;
            $slug = "{$slugBase}-{$suffix}";
        }

        [$user, $taller] = DB::transaction(function () use ($data, $slug) {
            $taller = Taller::create([
                'nombre' => $data['nombre_taller'],
                'slug' => $slug,
                'trial_termina_en' => now()->addDays(7),
            ]);

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            $taller->usuarios()->attach($user->id, ['role' => 'admin']);

            return [$user, $taller];
        });

        $expiresIn = (config('sanctum.expiration') ?: 720) * 60;
        $token = $user->createToken('panel', ['*']);

        return response()->json([
            'token' => [
                'access_token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_in' => $expiresIn,
                'expires_at' => now()->addSeconds($expiresIn)->toISOString(),
            ],
            'user' => $user,
            'memberships' => [[
                'taller_id' => $taller->id,
                'nombre' => $taller->nombre,
                'slug' => $taller->slug,
                'role' => 'admin',
            ]],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales no son correctas.'],
            ]);
        }

        $memberships = $this->memberships($user);

        if (empty($memberships) && ! $user->is_superadmin) {
            throw ValidationException::withMessages([
                'email' => ['Tu taller está pausado. Contactá al administrador.'],
            ]);
        }

        $expiresIn = (config('sanctum.expiration') ?: 720) * 60;
        $token = $user->createToken('panel', ['*']);

        return response()->json([
            'token' => [
                'access_token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_in' => $expiresIn,
                'expires_at' => now()->addSeconds($expiresIn)->toISOString(),
            ],
            'user' => $user,
            'memberships' => $memberships,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            ...$user->toArray(),
            'memberships' => $this->memberships($user),
        ]);
    }

    private function memberships(User $user): array
    {
        return $user->talleres
            ->filter(fn (Taller $taller) => $taller->activo)
            ->map(fn (Taller $taller) => [
                'taller_id' => $taller->id,
                'nombre' => $taller->nombre,
                'slug' => $taller->slug,
                'role' => $taller->pivot->role,
            ])->values()->all();
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    // Respuesta idéntica exista o no la cuenta — evita que alguien use este
    // endpoint para confirmar qué emails están registrados en el sistema.
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        Password::sendResetLink($data);

        return response()->json([
            'message' => 'Si el email está registrado, te enviamos un link para restablecer la contraseña.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $status = Password::reset(
            $data,
            function (User $user, string $password) {
                $user->update(['password' => Hash::make($password)]);
                $user->tokens()->delete();
            }
        );

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => ['El link no es válido o venció. Pedí uno nuevo.'],
            ]);
        }

        return response()->json(['message' => 'Contraseña actualizada. Ya podés iniciar sesión.']);
    }

    // Cambio de contraseña propio (requiere la contraseña actual), distinto
    // del reseteo que hace un admin sobre otro usuario desde UserController.
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['La contraseña actual no es correcta.'],
            ]);
        }

        $user->update(['password' => Hash::make($data['password'])]);

        return response()->json(['message' => 'Contraseña actualizada.']);
    }
}
