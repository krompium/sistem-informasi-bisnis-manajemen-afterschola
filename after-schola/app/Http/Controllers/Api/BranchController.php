<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** CRUD cabang (permission: manage branches) + upload foto cabang & metadata operasional. */
class BranchController extends Controller
{
    public function index(Request $request)
    {
        return BranchResource::collection(Branch::visibleTo($request->user())->orderBy('name')->get());
    }

    public function store(SaveBranchRequest $request)
    {
        $data = $request->validated();
        if ($photo = $request->file('photo')) {
            $data['photo_path'] = $photo->storeAs('branch-assets', 'branch-'.Str::uuid().'.'.$photo->extension(), 'public');
        }
        unset($data['photo']);

        $branch = Branch::create($data);

        return (new BranchResource($branch->refresh()))->response()->setStatusCode(201);
    }

    public function show(Branch $branch)
    {
        $this->authorize('view', $branch);

        return new BranchResource($branch);
    }

    public function update(SaveBranchRequest $request, Branch $branch)
    {
        $data = $request->validated();
        if ($photo = $request->file('photo')) {
            if ($branch->photo_path && Storage::disk('public')->exists($branch->photo_path)) {
                Storage::disk('public')->delete($branch->photo_path);
            }
            $data['photo_path'] = $photo->storeAs('branch-assets', 'branch-'.Str::uuid().'.'.$photo->extension(), 'public');
        }
        unset($data['photo']);

        $branch->update($data);

        return new BranchResource($branch->fresh());
    }
}
