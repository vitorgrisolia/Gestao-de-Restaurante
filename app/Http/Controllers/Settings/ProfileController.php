<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\PapelUsuario;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        try {
            DB::transaction(function () use ($user): void {
                $proprietarios = User::query()->where('papel', PapelUsuario::Proprietario)
                    ->orderBy('id')->lockForUpdate()->get(['id']);
                $usuarioBloqueado = User::query()->lockForUpdate()->findOrFail($user->id);

                if ($usuarioBloqueado->papel === PapelUsuario::Proprietario && $proprietarios->count() <= 1) {
                    throw ValidationException::withMessages([
                        'password' => 'A conta do último proprietário não pode ser excluída. Cadastre outro proprietário antes de continuar.',
                    ]);
                }

                $usuarioBloqueado->delete();
            });
        } catch (QueryException $exception) {
            if (! $this->exclusaoRestritaPorHistorico($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'password' => 'Esta conta possui registros de operação e não pode ser excluída. O histórico precisa ser preservado para auditoria.',
            ]);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function exclusaoRestritaPorHistorico(QueryException $exception): bool
    {
        $estadoSql = $exception->errorInfo[0] ?? null;
        $codigoBanco = (int) ($exception->errorInfo[1] ?? 0);

        return $estadoSql === '23503'
            || ($estadoSql === '23000' && $codigoBanco === 1451)
            || (in_array($codigoBanco, [19, 787], true) && str_contains($exception->getMessage(), 'FOREIGN KEY constraint failed'));
    }
}
