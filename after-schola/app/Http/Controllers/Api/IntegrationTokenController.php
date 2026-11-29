<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreIntegrationTokenRequest;
use App\Http\Resources\IntegrationTokenResource;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * SYS-05 / PRD 10.3: token integrasi untuk akun layanan Keuangan. Permission "manage integrations" dicek di route.
 * Token integrasi = nama berawalan "integration:" dan tanpa ability "*" (token login tidak pernah tampil atau bisa dicabut dari sini).
 */
class IntegrationTokenController extends Controller
{
    private const PREFIX = 'integration:';

    public function index(Request $request)
    {
        $actor = $request->user();

        return IntegrationTokenResource::collection($this->integrationTokens($actor)->with('tokenable:id,name,email')->latest('id')->get())
            ->additional(['service_accounts' => User::visibleTo($actor)->role('finance')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email'])]);
    }

    public function store(StoreIntegrationTokenRequest $request)
    {
        $data = $request->validated();
        $token = User::findOrFail($data['user_id'])->createToken(self::PREFIX.$data['name'], $data['abilities']);

        // Nilai token hanya muncul di respons ini; yang tersimpan hanya hash-nya.
        return (new IntegrationTokenResource($token->accessToken->load('tokenable:id,name,email')))
            ->additional(['token' => $token->plainTextToken])
            ->response()->setStatusCode(201);
    }

    public function destroy(Request $request, string $id)
    {
        $this->integrationTokens($request->user())->findOrFail($id)->delete();

        return response()->noContent();
    }

    private function integrationTokens(User $actor)
    {
        $query = PersonalAccessToken::where('name', 'like', self::PREFIX.'%')->where('abilities', 'not like', '%"*"%');

        if (! $actor->hasAllBranches()) {
            $query->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', User::visibleTo($actor)->select('users.id'));
        }

        return $query;
    }
}
