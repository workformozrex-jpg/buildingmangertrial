<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Services\AgreementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    private function upload(int $kilobytes = 10): array
    {
        return [
            'documentable_type' => 'tenant', 'documentable_id' => $this->tenant->id,
            'doc_type' => 'lease_agreement', 'id_number' => '1234 5678',
            'file' => UploadedFile::fake()->create('sample.pdf', $kilobytes, 'application/pdf'),
        ];
    }

    public function test_private_upload_masks_id_and_enforces_access_to_the_original_and_file(): void
    {
        Storage::fake('local');
        $this->loginAs('manager');
        $this->postJson('/api/documents', $this->upload())->assertCreated()
            ->assertJsonMissingPath('path')->assertJsonMissingPath('id_number')
            ->assertJsonPath('id_number_masked', 'XXXX5678');
        $doc = Document::sole();
        Storage::disk('local')->assertExists($doc->path);
        $this->assertNotSame('1234 5678', $doc->getRawOriginal('id_number'));
        $this->getJson("/api/documents/$doc->id/id-number")->assertForbidden();
        $this->loginAs('admin');
        $this->getJson("/api/documents/$doc->id/id-number")->assertOk()->assertJsonPath('id_number', '1234 5678');
        $this->loginAs('tenant');
        $url = "/api/portal/documents/$doc->id/download";
        $this->getJson($url)->assertDownload('sample.pdf');
        Storage::disk('local')->delete($doc->path);
        $this->getJson($url)->assertNotFound();
    }

    public function test_oversized_attachment_leaves_neither_metadata_nor_a_file(): void
    {
        Storage::fake('local');
        $this->loginAs('admin');
        $this->postJson('/api/documents', $this->upload(20481))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_generated_word_agreement_is_valid_xml_with_special_characters_in_inventory(): void
    {
        $this->tenant->update([
            'name' => 'A & B Offices',
            'handover_items' => [['item' => 'Keys & cards <Main>', 'qty' => 2]],
        ]);
        $path = app(AgreementService::class)->make($this->tenant);
        try {
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($path));
            $content = $zip->getFromName('word/document.xml');
            $zip->close();
            $doc = new \DOMDocument();
            $this->assertTrue($doc->loadXML($content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING));
            $this->assertStringContainsString('A & B OFFICES', strtoupper($doc->textContent));
            $this->assertStringContainsString('Keys & cards <Main>', $doc->textContent);
        } finally {
            unlink($path);
        }
    }
}
