<?php

namespace App\Services;

use App\Models\AdmissionUploadDocument;
use Illuminate\Support\Facades\Storage;

class AdmissionDocumentStorage
{
    public function directory(string $school, string $formId): ?string
    {
        if (! preg_match('/\A[A-Z0-9]+\z/', $school)
            || ! preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9_. -]*\z/', $formId)
            || rtrim($formId, '. ') !== $formId) {
            return null;
        }

        return "{$school}/admission_form/{$formId}";
    }

    public function locate(AdmissionUploadDocument $document, string $school): ?array
    {
        $path = ltrim(str_replace('\\', '/', trim((string) $document->image_name)), '/');
        $name = basename($path);
        if (in_array($name, ['', '.', '..'], true)) {
            return null;
        }

        $disk = Storage::disk('public');
        $directory = $this->directory($school, (string) $document->form_id);
        $candidates = $directory === null ? [] : ["{$directory}/{$name}"];
        $candidates[] = "admission_documents/{$name}";
        if (! str_contains($path, '..')) {
            $candidates[] = $path;
            $candidates[] = "admission_documents/{$path}";
        }

        foreach (array_unique($candidates) as $candidate) {
            if ($disk->fileExists($candidate)) {
                return ['absolute' => $disk->path($candidate), 'url' => $this->url($candidate)];
            }
        }

        foreach (["admission_documents/{$name}", "uploads/admission_documents/{$name}"] as $candidate) {
            if (is_file(public_path($candidate))) {
                return ['absolute' => public_path($candidate), 'url' => asset($this->encodePath($candidate))];
            }
        }

        foreach ($disk->files('admission_documents') as $file) {
            if (strcasecmp(basename($file), $name) === 0) {
                return ['absolute' => $disk->path($file), 'url' => $this->url($file)];
            }
        }

        return null;
    }

    public function url(string $path): string
    {
        return asset('storage/'.$this->encodePath($path));
    }

    private function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
