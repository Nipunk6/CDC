<?php

namespace App\Http\Controllers;

use App\Services\FileUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyFileUploadController extends Controller
{
    public function __construct(private readonly FileUploadService $fileUploadService)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company) {
            return response()->json(['message' => 'Company profile not found.'], 404);
        }

        $validated = $request->validate([
            'file' => array_merge(['required'], FileUploadService::rules('company_form_file')),
        ]);

        $upload = $this->fileUploadService->store($validated['file'], 'company_form_file', $company, (string) $company->id);
        $uploaded = [
            'path' => $upload->stored_path,
            'url' => $this->fileUploadService::url($upload),
            'name' => $upload->original_name,
            'size' => $upload->size,
            'mime' => $upload->mime ?: 'application/octet-stream',
        ];

        return response()->json([
            'message' => 'File uploaded successfully.',
            'file' => $uploaded,
        ], 201);
    }
}
