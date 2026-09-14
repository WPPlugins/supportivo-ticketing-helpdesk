<?php
defined('ABSPATH') || exit;

interface Supportivo_File_Provider_Interface {

    public function get_id(): string;

    public function get_label(): string;

    /**
     * Upload raw file, return provider_ref
     */
    public function upload(array $file, array $context): array;

    /**
     * Hard delete by provider reference
     */
    public function delete(string $provider_ref): bool;

    /**
     * Direct access URL (if allowed)
     */
    public function get_url(string $provider_ref): ?string;

    public function supports_preview(): bool;

    public function get_preview_url(string $provider_ref, array $args = []): ?string;

    /**
     * Absolute filesystem path for inline preview rendering (stream() forces
     * attachment/octet-stream, which is wrong for preview). Null if the
     * provider can't expose a local path (e.g. remote storage).
     */
    public function get_absolute_path(string $provider_ref): ?string;

    /**
     * Stream file to output
     */
    public function stream($file): void;
}