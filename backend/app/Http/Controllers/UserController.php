<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('dni', 'ilike', "%{$search}%");
            });
        }

        if ($role = $request->input('role')) {
            $query->where('role', $role);
        }

        if ($request->has('active')) {
            $query->where('active', filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN));
        }

        $users = $query
            ->orderBy('name')
            ->paginate($request->input('per_page', 20));

        return response()->json($users);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => $user,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeUserInput($request);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:100'],
            'email'    => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'dni'      => ['required', 'regex:/^\d{8}$/', Rule::unique('users', 'dni')],
            'phone'    => ['nullable', 'string', 'max:15'],
            'password' => ['required', 'string', 'min:8'],
            'role'     => ['required', Rule::in(User::ROLES)],
            'active'   => ['nullable', 'boolean'],
        ], [
            'dni.required' => 'El DNI es obligatorio.',
            'dni.regex'    => 'El DNI debe tener exactamente 8 dígitos.',
            'dni.unique'   => 'Este DNI ya está registrado.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.min'      => 'La contraseña debe tener mínimo 8 caracteres.',
        ]);

        $user = User::create([
            'name'     => $data['name'],
            'email'    => $data['email'] ?? null,
            'dni'      => $data['dni'],
            'phone'    => $data['phone'] ?? null,
            'password' => $data['password'],
            'role'     => $data['role'],
            'active'   => $data['active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Usuario creado correctamente.',
            'data'    => $user,
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id && $request->has('active') && ! $request->boolean('active')) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes desactivar tu propia cuenta.',
            ], 422);
        }

        $this->normalizeUserInput($request);

        $rules = [
            'name'   => ['sometimes', 'string', 'max:100'],
            'email'  => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'dni'    => ['sometimes', 'regex:/^\d{8}$/', Rule::unique('users', 'dni')->ignore($user->id)],
            'phone'  => ['nullable', 'string', 'max:15'],
            'role'   => ['sometimes', Rule::in(User::ROLES)],
            'active' => ['nullable', 'boolean'],
        ];

        if ($request->filled('password')) {
            $rules['password'] = ['string', 'min:8'];
        }

        $data = $request->validate($rules, [
            'dni.regex'  => 'El DNI debe tener exactamente 8 dígitos.',
            'dni.unique' => 'Este DNI ya está registrado.',
            'password.min' => 'La contraseña debe tener mínimo 8 caracteres.',
        ]);

        if ($user->id === $request->user()->id && isset($data['role']) && $data['role'] !== $user->role) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes cambiar tu propio rol.',
            ], 422);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Usuario actualizado correctamente.',
            'data'    => $user,
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if (! $request->user()?->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Solo un administrador puede eliminar usuarios.',
            ], 403);
        }

        if ($user->id === $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes eliminar tu propia cuenta.',
            ], 422);
        }

        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'Usuario eliminado correctamente.',
        ]);
    }

    private function normalizeUserInput(Request $request): void
    {
        if ($request->has('email') && ! $request->filled('email')) {
            $request->merge(['email' => null]);
        }

        if ($request->has('phone') && ! $request->filled('phone')) {
            $request->merge(['phone' => null]);
        }
    }
}
