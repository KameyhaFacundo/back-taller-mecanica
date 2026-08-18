<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::orderBy('name');

        if ($request->filled('q')) {
            $q = $request->string('q');
            $query->where(fn ($qq) => $qq->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }

    /**
     * Lightweight, non-admin-gated list for pickers (e.g. assigning a técnico
     * to an order) — any authenticated user can see who's on staff, but only
     * admins can manage accounts via index()/store()/update()/destroy().
     */
    public function opciones(): JsonResponse
    {
        return response()->json(User::orderBy('name')->get(['id', 'name', 'role']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['sometimes', Rule::in(['admin', 'empleado'])],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'] ?? 'empleado',
        ]);

        return response()->json($user, 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', 'string', 'min:6'],
            'role' => ['sometimes', Rule::in(['admin', 'empleado'])],
        ]);

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        $user->update($data);

        return response()->json($user);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json(['message' => 'No podés eliminar tu propio usuario.'], 422);
        }

        $user->delete();

        return response()->json(['message' => 'Usuario eliminado.']);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate(['rows' => ['required', 'array']]);

        $creados = 0;
        $errores = [];

        DB::transaction(function () use ($request, &$creados, &$errores) {
            foreach ($request->input('rows') as $index => $row) {
                $validator = Validator::make($row, [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'email', Rule::unique('users', 'email')],
                    'password' => ['required', 'string', 'min:6'],
                    'role' => ['sometimes', Rule::in(['admin', 'empleado'])],
                ]);

                if ($validator->fails()) {
                    $errores[] = 'Fila '.($index + 1).': '.$validator->errors()->first();
                    continue;
                }

                $data = $validator->validated();
                User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => Hash::make($data['password']),
                    'role' => $data['role'] ?? 'empleado',
                ]);
                $creados++;
            }
        });

        return response()->json(['creados' => $creados, 'fallos' => count($errores), 'errores' => $errores]);
    }
}
