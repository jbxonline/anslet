<?php

namespace Anslet\Console;

use Anslet\Http\Controllers\EditorAssetController;
use Anslet\Http\Controllers\RealtimeController;
use Anslet\Mcp\OAuth\Endpoint;
use Anslet\Models\McpConnection;
use Anslet\Models\Section;
use Anslet\Roles\RoleUsers;
use Anslet\Support\HostLayouts;
use Anslet\Support\KnowledgeBaseStorage;
use Anslet\Support\Realtime;
use Anslet\TicketEmail\TicketEmail;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\McpServiceProvider;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

class Doctor extends Command
{
    protected $signature = 'anslet:doctor {--strict : Fail on warnings as well as errors}';

    protected $description = 'Check the Anslet installation and enabled integrations without changing application data';

    private int $passed;

    private int $warnings;

    private int $errors;

    public function handle(Migrator $migrator): int
    {
        $this->passed = $this->warnings = $this->errors = 0;
        $this->info('Anslet installation checks');
        $this->newLine();

        $this->check('Laravel version', 'supported', 'This version of Anslet requires Laravel 13.',
            fn () => str_starts_with(app()->version(), '13.'));

        $migrated = $this->check('Database migrations', 'complete',
            'Check the database connection and permissions, then run php artisan migrate:status.',
            fn () => $this->migrated($migrator));

        $this->check('Administrator access', 'configured',
            'Configure anslet.admins.emails, a Spatie role on a user model with HasRoles, or the anslet.admin gate.',
            $this->adminConfigured(...), warning: true);

        $this->check('Host layouts', config('anslet.layouts') ? 'available' : 'optional (standalone mode)',
            'Check the names and Blade components in anslet.layouts.',
            fn () => $this->layoutsAvailable($migrated), warning: true);

        if (! $migrated && config('anslet.knowledge-base.storage.driver') === 'database') {
            $this->line('  – Knowledge base storage skipped until database migrations pass.');
        } else {
            $this->check('Knowledge base storage', 'accessible',
                'Set anslet.knowledge-base.storage to use the database or a readable, writable private disk.',
                $this->storageAccessible(...));
        }

        $this->check('Search engine', 'configured',
            'Check Scout and its client package. Disk storage requires an external anslet.knowledge-base.scout.driver.',
            function () {
                KnowledgeBaseStorage::engine();

                return true;
            });

        $this->check('Editor assets', 'available',
            'Reinstall the package with resources/dist/editor.js and editor.css, or run npm run build in a source checkout.',
            fn () => $this->assetAvailable(EditorAssetController::ASSET.'js') && $this->assetAvailable(EditorAssetController::ASSET.'css'));

        if (config('anslet.mcp.enabled') === true) {
            $this->check('Agent connections', 'configured',
                'Check the HTTPS APP_URL, Laravel MCP discovery, the default guard and its user provider, then run php artisan migrate.',
                fn () => app()->getProvider(McpServiceProvider::class) && McpConnection::provider()
                    && Endpoint::allows(config('app.url')) && Schema::hasTable('anslet_mcp_clients')
                    && Schema::hasColumns('anslet_mcp_connections', ['client_id', 'refresh_hash', 'access_expires_at']), warning: true);
        }

        if (config('anslet.ticket_email.enabled')) {
            $this->check('Ticket email', 'configured',
                'Check the Laravel mailer selected by ANSLET_TICKET_EMAIL_MAILER or mail.default.',
                $this->ticketEmailConfigured(...), warning: true);
        }

        if (config('anslet.realtime.enabled')) {
            $this->check('Live channels', 'configured',
                'Configure a supported default broadcaster and its PHP client. Channels fall back to polling.',
                fn () => $this->assetAvailable(RealtimeController::ASSET)
                    ? Realtime::options() !== null
                    : 'Restore resources/dist/realtime.js from the package.', warning: true);
        }

        $this->newLine();
        $this->line($this->passed.' '.Str::plural('check', $this->passed).' passed, '
            .$this->warnings.' '.Str::plural('warning', $this->warnings).', '
            .$this->errors.' '.Str::plural('error', $this->errors));

        return $this->errors || ($this->warnings && $this->option('strict')) ? self::FAILURE : self::SUCCESS;
    }

    /** @param Closure(): (bool|string) $probe Return a specific remedy when the cause is known. */
    private function check(string $label, string $success, string $remedy, Closure $probe, bool $warning = false): bool
    {
        try {
            $result = $probe();
        } catch (Throwable) {
            // Driver exceptions can contain connection strings and credentials.
            $result = false;
        }

        if ($result === true) {
            $this->passed++;
            $this->info("  ✓ $label $success");

            return true;
        }

        $remedy = is_string($result) ? $result : $remedy;
        if ($warning) {
            $this->warnings++;
            $this->warn("  ! $label — $remedy");
        } else {
            $this->errors++;
            $this->error("  ✗ $label — $remedy");
        }

        return false;
    }

    private function migrated(Migrator $migrator): bool|string
    {
        $files = $migrator->getMigrationFiles(__DIR__.'/../../database/migrations');
        if (! $files) {
            return 'Restore the database/migrations directory from the Anslet package.';
        }
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        $pending = count(array_diff(array_keys($files), $ran));
        if ($pending > 0) {
            return $pending.' pending Anslet '.Str::plural('migration', $pending).'. Run php artisan migrate.';
        }

        return Schema::hasColumns('anslet_sections', ['prefix', 'navigation', 'layout']) && Schema::hasTable('anslet_settings')
            ? true : 'Migration history is current but the Anslet schema is incomplete. Check the database and migration history.';
    }

    private function adminConfigured(): bool
    {
        if (Gate::has('anslet.admin')) {
            return true;
        }

        $admins = config('anslet.admins');
        $emails = $admins['emails'] ?? [];
        if (is_array($emails) && array_any($emails, fn ($email) => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL))) {
            return true;
        }

        $role = $admins['role_id'] ?? $admins['role'] ?? null;

        return (is_int($role) || is_string($role)) && filled($role)
            && in_array(HasRoles::class, class_uses_recursive(RoleUsers::model()), true);
    }

    private function layoutsAvailable(bool $migrated): bool|string
    {
        $layouts = config('anslet.layouts');
        $available = HostLayouts::options();
        if (! is_array($layouts) || count($layouts) !== count($available)) {
            return false;
        }

        if ($migrated && Section::query()->whereNotNull('layout')->whereNotIn('layout', array_keys($available))->exists()) {
            return 'A section uses a removed layout. Restore its key in anslet.layouts or select another layout on the dashboard.';
        }

        return true;
    }

    private function storageAccessible(): bool|string
    {
        $disk = KnowledgeBaseStorage::disk();
        if ($disk === null) {
            return Schema::hasColumns('anslet_knowledge_base_articles', ['markdown', 'storage_disk'])
                && Schema::hasColumns('anslet_knowledge_base_images', ['data_uri', 'storage_disk'])
                ? true : 'Check the article and image tables and run php artisan migrate for pending migrations.';
        }

        $config = config('filesystems.disks')[$disk];
        if ($config['read-only'] ?? false) {
            return false;
        }
        if (($config['driver'] ?? null) === 'local') {
            // Resolving a local Flysystem adapter can create its root directory.
            $root = $config['root'] ?? null;

            return is_string($root) && is_dir($root) && is_readable($root) && is_writable($root);
        }

        // An empty remote disk is valid. A failed metadata request raises an exception.
        Storage::disk($disk)->exists('anslet/knowledge-base');

        return true;
    }

    private function assetAvailable(string $path): bool
    {
        return is_file($path) && is_readable($path) && filesize($path) > 0;
    }

    private function ticketEmailConfigured(): bool|string
    {
        if (blank(config('anslet.ticket_email.reply_to'))) {
            return 'Enabled without a reply address. Set ANSLET_TICKET_EMAIL_REPLY_TO.';
        }
        if (! TicketEmail::available()) {
            return 'Check APP_KEY, the sender and ANSLET_TICKET_EMAIL_REPLY_TO. Use up to 11 characters before the @ sign.';
        }
        $secret = config('anslet.ticket_email.webhook_secret');
        if ($secret !== null && (! is_string($secret) || strlen($secret) < TicketEmail::MIN_WEBHOOK_SECRET_LENGTH)) {
            return 'Set ANSLET_TICKET_EMAIL_WEBHOOK_SECRET to at least '.TicketEmail::MIN_WEBHOOK_SECRET_LENGTH.' bytes or omit it for PHP replies.';
        }

        $mailer = config('anslet.ticket_email.mailer') ?: config('mail.default');
        Mail::mailer($mailer);
        $sender = config('anslet.ticket_email.from') ?? config("mail.mailers.$mailer.from.address", config('mail.from.address'));
        if (! is_string($sender) || ! filter_var($sender, FILTER_VALIDATE_EMAIL)) {
            return 'Set ANSLET_TICKET_EMAIL_FROM or configure a valid sender on the Laravel mailer.';
        }

        return true;
    }
}
