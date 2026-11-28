<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    protected function notFound(string $message): never
    {
        abort(response()->json(['message' => $message], 404));
    }

    /**
     * Находит запись по id из URL или отвечает 404 {"message": ...}.
     */
    protected function findOrFail(Builder $query, mixed $id, string $message): Model
    {
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            $this->notFound($message);
        }

        return $query->find($id) ?? $this->notFound($message);
    }

    /**
     * Пользователь из URL (/users/{user-id}/...): 404, если его нет,
     * 403, если это не текущий авторизованный пользователь.
     */
    protected function ownUser(Request $request, mixed $userId): User
    {
        /** @var User $user */
        $user = $this->findOrFail(User::query(), $userId, 'User not found');

        if (! $user->is($request->user())) {
            abort(response()->json(['message' => 'Forbidden'], 403));
        }

        return $user;
    }
}
