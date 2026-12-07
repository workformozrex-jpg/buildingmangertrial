<?php

namespace App\Http\Controllers\Api;

use App\Models\Contact;
use App\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Upload / download / delete files: lease documents, ID proofs, bills. Files live on the private "local" disk. */
class DocumentController extends ApiController
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'documentable_type' => ['required', Rule::in(array_keys(Document::OWNER_TYPES))],
            'documentable_id' => 'required|integer',
            'doc_type' => 'required|string|max:50',
            'file' => 'required|file|max:20480|mimes:pdf,jpg,jpeg,png,webp,heic,heif,doc,docx',
            'id_number' => 'nullable|string|max:50',
            'expiry_date' => 'nullable|date',
        ]);

        $owner = (Document::OWNER_TYPES[$data['documentable_type']])::findOrFail($data['documentable_id']);
        $this->authorizeOwner($request, $owner);

        $file = $request->file('file');
        $path = $file->store("documents/{$data['documentable_type']}/{$owner->getKey()}", 'local');

        $doc = Document::create([
            'documentable_type' => $data['documentable_type'],
            'documentable_id' => $owner->getKey(),
            'doc_type' => $data['doc_type'],
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'id_number' => $data['id_number'] ?? null,
            'expiry_date' => $data['expiry_date'] ?? null,
            'uploaded_by' => $request->user()->id,
        ]);

        return response()->json($doc, 201);
    }

    public function download(Request $request, Document $document)
    {
        $owner = $document->owner();
        abort_unless($owner, 404);
        $this->authorizeOwner($request, $owner);
        abort_unless(Storage::disk('local')->exists($document->path), 404, 'File missing on server.');

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    /** Full (unmasked) ID number — admin only. */
    public function revealId(Request $request, Document $document)
    {
        abort_unless($request->user()->isAdmin(), 403);

        return ['id_number' => $document->idNumberPlain()];
    }

    public function destroy(Request $request, Document $document)
    {
        $owner = $document->owner();
        if ($owner) {
            $this->authorizeOwner($request, $owner);
        }
        Storage::disk('local')->delete($document->path);
        $document->delete();

        return response()->noContent();
    }

    private function authorizeOwner(Request $request, Model $owner): void
    {
        if ($owner instanceof Contact) {
            return; // directory is shared across buildings
        }
        $buildingId = match (true) {
            isset($owner->building_id) => $owner->building_id,
            $owner instanceof \App\Models\Building => $owner->id,
            $owner instanceof \App\Models\ElectricityBill => $owner->tenant->building_id,
            default => null,
        };
        $this->ensureBuilding($request, $buildingId);
    }
}
