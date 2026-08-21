<?php

namespace App\Http\Controllers;

use App\Models\Taller;
use App\Models\User;
use App\Support\CurrentTaller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $taller = $this->tallerActivo();

        $query = User::whereHas('talleres', fn ($q) => $q->where('talleres.id', $taller->id))
            ->with(['talleres' => fn ($q) => $q->where('talleres.id', $taller->id)])
            ->orderBy('name');

        if ($request->filled('q')) {
            $q = $request->string('q');
            $query->where(fn ($qq) => $qq->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
        }

        $paginator = $query->paginate($request->integer('per_page', 25));
        $paginator->getCollection()->transform(fn (User $user) => $this->conRolActivo($user, $taller));

        return response()->json($paginator);
    }

    /**
     * Lightweight, non-admin-gated list for pickers (e.g. assigning a técnico
     * to an order) — any authenticated user can see who's on staff, but only
     * admins can manage accounts via index()/store()/update()/destroy().
     */
    public function opciones(): JsonResponse
    {
        $taller = $this->tallerActivo();

        $usuarios = User::whereHas('talleres', fn ($q) => $q->where('talleres.id', $taller->id))
            ->with(['talleres' => fn ($q) => $q->where('talleres.id', $taller->id)])
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json($usuarios->map(fn (User $user) => $this->conRolActivo($user, $taller))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $taller = $this->tallerActivo();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['sometimes', Rule::in(['admin', 'empleado'])],
        ]);

        $role = $data['role'] ?? 'empleado';
        $user = User::where('email', $data['email'])->first();

        if ($user) {
            if ($user->talleres()->where('talleres.id', $taller->id)->exists()) {
                return response()->json(['message' => 'Ese usuario ya pertenece a este taller.'], 409);
            }
        } else {
            if (empty($data['password'])) {
                throw ValidationException::withMessages([
                    'password' => ['La contraseña es obligatoria para dar de alta un usuario nuevo.'],
                ]);
            }

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);
        }

        $taller->usuarios()->attach($user->id, ['role' => $role]);

        return response()->json($this->conRolActivo($user, $taller), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $taller = $this->tallerActivo();
        $this->asegurarMiembro($user, $taller);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', 'string', 'min:6'],
            'role' => ['sometimes', Rule::in(['admin', 'empleado'])],
        ]);

        $role = $data['role'] ?? null;
        unset($data['role']);

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        if (! empty($data)) {
            $user->update($data);
        }

        if ($role) {
            $taller->usuarios()->updateExistingPivot($user->id, ['role' => $role]);
        }

        return response()->json($this->conRolActivo($user->fresh(), $taller));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json(['message' => 'No podés eliminar tu propio usuario.'], 422);
        }

        $taller = $this->tallerActivo();
        $this->asegurarMiembro($user, $taller);

        $taller->usuarios()->detach($user->id);

        if ($user->talleres()->count() === 0) {
            $user->delete();
        }

        return response()->json(['message' => 'Usuario eliminado.']);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array']]);

        $taller = $this->tallerActivo();
        $creados = 0;
        $errores = [];

        DB::transaction(function () use ($request, $taller, &$creados, &$errores) {
            foreach ($request->input('rows') as $index => $row) {
                $validator = Validator::make($row, [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'email'],
                    'password' => ['nullable', 'string', 'min:6'],
                    'role' => ['sometimes', Rule::in(['admin', 'empleado'])],
                ]);

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                $data = $validator->validated();
                $role = $data['role'] ?? 'empleado';
                $user = User::where('email', $data['email'])->first();

                if ($user) {
                    if ($user->talleres()->where('talleres.id', $taller->id)->exists()) {
                        $errores[] = 'Fila '.($index + 1).': ese usuario ya pertenece a este taller.';
                        continue;
                    }
                } elseif (empty($data['password'])) {
                    $errores[] = 'Fila '.($index + 1).': la contraseña es obligatoria para un usuario nuevo.';
                    continue;
                } else {
                    $user = User::create([
                        'name' => $data['name'],
                        'email' => $data['email'],
                        'password' => Hash::make($data['password']),
                    ]);
                }

                $taller->usuarios()->attach($user->id, ['role' => $role]);
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }

    private function tallerActivo(): Taller
    {
        return app(CurrentTaller::class)->taller();
    }

    private function asegurarMiembro(User $user, Taller $taller): void
    {
        if (! $user->talleres()->where('talleres.id', $taller->id)->exists()) {
            abort(404);
        }
    }

    private function conRolActivo(User $user, Taller $taller): User
    {
        $user->role = $user->talleres->first()?->pivot->role
            ?? $user->talleres()->where('talleres.id', $taller->id)->first()?->pivot->role;

        return $user->makeHidden('talleres');
    }
}
