<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Lease;
use App\Models\Listing;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function listingIndex(Request $request, Listing $listing)
    {
        $this->authorize('update', $listing);

        return ApiResponse::ok($listing->documents()->with('uploader:id,name')->get()->map($this->present(...)));
    }

    public function listingStore(Request $request, Listing $listing)
    {
        $this->authorize('update', $listing);

        $document = $this->storeDocument($request, $listing);

        return ApiResponse::ok($this->present($document), status: 201);
    }

    public function leaseIndex(Request $request, Lease $lease)
    {
        $this->authorize('view', $lease);

        return ApiResponse::ok($lease->documents()->with('uploader:id,name')->get()->map($this->present(...)));
    }

    public function leaseStore(Request $request, Lease $lease)
    {
        $this->authorize('manage', $lease);

        $document = $this->storeDocument($request, $lease);

        return ApiResponse::ok($this->present($document), status: 201);
    }

    /** Streams the document — mirrors Admin\TenantKycController::document() exactly. */
    public function show(Request $request, Document $document)
    {
        $this->authorize($document->documentable instanceof Lease ? 'view' : 'update', $document->documentable);

        if (! Storage::disk('local')->exists($document->path)) {
            return ApiResponse::error('not_found', 'Document file is missing.', 404);
        }

        return Storage::disk('local')->response($document->path, $document->original_name);
    }

    public function destroy(Request $request, Document $document)
    {
        $this->authorize($document->documentable instanceof Lease ? 'manage' : 'update', $document->documentable);

        Storage::disk('local')->delete($document->path);
        $document->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    private function storeDocument(Request $request, Listing|Lease $documentable): Document
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf,doc,docx', 'max:10240'],
            'category' => ['required', 'string', 'max:60'],
        ]);

        $path = $data['file']->store('documents', 'local');

        return $documentable->documents()->create([
            'category' => $data['category'],
            'path' => $path,
            'original_name' => $data['file']->getClientOriginalName(),
            'uploaded_by' => $request->user()->id,
        ]);
    }

    private function present(Document $document): array
    {
        return [
            'id' => $document->id,
            'category' => $document->category,
            'original_name' => $document->original_name,
            'uploaded_by' => $document->uploader->name ?? null,
            'download_url' => "/api/v1/documents/{$document->id}",
            'created_at' => $document->created_at->toIso8601String(),
        ];
    }
}
