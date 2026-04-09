<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class AirtableService
{
    protected string $baseUrl;
    protected string $apiKey;

    public function __construct()
    {
        $this->apiKey  = config('services.airtable.api_key');
        $baseId        = config('services.airtable.base_id');
        $this->baseUrl = "https://api.airtable.com/v0/{$baseId}";
    }

    public function createRecord(string $table, array $fields): array
    {
        $response = Http::withToken($this->apiKey)
            ->withoutVerifying()
            ->post("{$this->baseUrl}/{$table}", [
                'fields' => $fields,
            ]);

        return $response->json();
    }

    // ← Add this new method
    public function updateRecord(string $table, string $recordId, array $fields): array
    {
        $response = Http::withToken($this->apiKey)
            ->withoutVerifying()
            ->patch("{$this->baseUrl}/{$table}/{$recordId}", [
                'fields' => $fields,
            ]);

        return $response->json();
    }
}
