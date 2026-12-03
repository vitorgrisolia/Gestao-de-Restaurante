<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

class PasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    /** @param Request $request */
    public function toResponse(mixed $request): JsonResponse|RedirectResponse
    {
        $mensagem = 'Se o e-mail estiver cadastrado, você receberá as instruções para redefinir a senha.';

        return $request->wantsJson()
            ? new JsonResponse(['message' => $mensagem])
            : back()->with('status', $mensagem);
    }
}
