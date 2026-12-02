<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\SectionResource;
use App\Models\Section;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SectionController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        return SectionResource::collection(Section::query()->orderBy('sort')->orderBy('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireManager();

        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $section = Section::create([
            'name' => $data['name'],
            'sort' => (Section::query()->max('sort') ?? 0) + 1,
        ]);

        return (new SectionResource($section))->response()->setStatusCode(201);
    }

    public function update(Request $request, Section $section): SectionResource
    {
        $this->requireManager();

        $section->update($request->validate(['name' => ['required', 'string', 'max:60']]));

        return new SectionResource($section);
    }

    public function destroy(Section $section): JsonResponse
    {
        $this->requireManager();

        $section->delete();

        return response()->json(null, 204);
    }

    /** Drag-to-reorder: send every section id in the new order. */
    public function reorder(Request $request): AnonymousResourceCollection
    {
        $this->requireManager();

        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', Rule::exists('sections', 'id')->where('household_id', $this->household()->id)],
        ])['ids'];

        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $i => $id) {
                Section::query()->whereKey($id)->update(['sort' => $i + 1]);
            }
        });

        return $this->index();
    }
}
