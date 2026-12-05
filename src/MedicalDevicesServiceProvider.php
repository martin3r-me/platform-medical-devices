<?php

namespace Platform\MedicalDevices;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Platform\Core\PlatformCore;
use Platform\Core\Routing\ModuleRouter;
use Platform\MedicalDevices\Services\CoreObservationClient;
use Platform\MedicalDevices\Services\GdtParser;
use Platform\MedicalDevices\Services\GdtWriter;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Medizinische Messgeräte — Praxis-Modul.
 *
 * Verantwortung: Geräte-Registry (+ Token), GDT-Eingang (Token-API, Ziel des lokalen
 * Windows-Agents), Parsing/Matching/Strip, Arzt-Bestätigung, und Weiterleitung an den
 * blinden sovra-Core über die Bridge (CoreObservationClient).
 */
class MedicalDevicesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/medical-devices.php', 'medical-devices');

        $this->app->singleton(GdtParser::class, fn () => new GdtParser());
        $this->app->singleton(GdtWriter::class, fn () => new GdtWriter());
        $this->app->singleton(CoreObservationClient::class, fn ($app) => new CoreObservationClient(
            (string) config('medical-devices.core.base'),
            (string) config('medical-devices.core.token'),
            (int) config('medical-devices.core.timeout', 8),
        ));
    }

    public function boot(): void
    {
        if (
            config()->has('medical-devices.routing') &&
            config()->has('medical-devices.navigation') &&
            // Ältere Core-Stände (z.B. nodera) kennen modulesTableExists() noch nicht.
            (method_exists(PlatformCore::class, 'modulesTableExists')
                ? PlatformCore::modulesTableExists()
                : Schema::hasTable('modules'))
        ) {
            PlatformCore::registerModule([
                'key'        => 'medical-devices',
                'title'      => 'Medizinische Messgeräte',
                'routing'    => config('medical-devices.routing'),
                'guard'      => config('medical-devices.guard'),
                'navigation' => config('medical-devices.navigation'),
                'sidebar'    => config('medical-devices.sidebar'),
            ]);
        }

        if (PlatformCore::getModule('medical-devices')) {
            ModuleRouter::group('medical-devices', function () {
                $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
            });
        }

        // GDT-Eingang: Token-API (Ziel des lokalen Windows-Agents). Kein Web-Auth,
        // stattdessen Geräte-Token (Bearer) → Gerät + Team werden aufgelöst.
        $this->app['router']->aliasMiddleware('medical-devices.device.token', \Platform\MedicalDevices\Http\Middleware\DeviceTokenAuth::class);
        Route::prefix('api/medical-devices')
            ->middleware(['api', 'medical-devices.device.token'])
            ->group(__DIR__ . '/../routes/api.php');

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'medical-devices');

        $this->registerLivewireComponents();

        $this->registerTools();

        // Read-back: Messwerte-Panel an die patient-Akte andocken (wenn patient-Modul da ist).
        try {
            resolve(\Platform\Patient\Services\PatientPanelRegistry::class)
                ->register(new \Platform\MedicalDevices\Patient\CoreObservationsPanel());
        } catch (\Throwable $e) {
            // patient-Modul nicht verfügbar — ignorieren.
        }

        // Read-back: Messwerte in den encounter-Akte-Verlauf einspeisen (wenn encounter da ist).
        try {
            resolve(\Platform\Encounter\Services\JournalRegistry::class)
                ->register(new \Platform\MedicalDevices\Journal\CoreObservationsJournalProvider());
        } catch (\Throwable $e) {
            // encounter-Modul nicht verfügbar — ignorieren.
        }
    }

    /**
     * MCP/LLM-Tools: Geräte-Registry (anlegen, Token ausstellen/rotieren, pflegen)
     * und Warteliste "Test am Gerät starten".
     */
    protected function registerTools(): void
    {
        try {
            $registry = resolve(\Platform\Core\Tools\ToolRegistry::class);

            $registry->register(new \Platform\MedicalDevices\Tools\ListDefinitionsTool());
            $registry->register(new \Platform\MedicalDevices\Tools\ListDevicesTool());
            $registry->register(new \Platform\MedicalDevices\Tools\CreateDeviceTool());
            $registry->register(new \Platform\MedicalDevices\Tools\UpdateDeviceTool());
            $registry->register(new \Platform\MedicalDevices\Tools\RotateDeviceTokenTool());
            $registry->register(new \Platform\MedicalDevices\Tools\DeleteDeviceTool());
            $registry->register(new \Platform\MedicalDevices\Tools\ListOrdersTool());
            $registry->register(new \Platform\MedicalDevices\Tools\CreateOrderTool());
            $registry->register(new \Platform\MedicalDevices\Tools\CancelOrderTool());
        } catch (\Throwable $e) {
            \Log::warning('MedicalDevices: tool registration failed', ['error' => $e->getMessage()]);
        }
    }

    /** Datei src/Livewire/Inbox/Index.php -> alias medical-devices.inbox.index */
    protected function registerLivewireComponents(): void
    {
        $basePath = __DIR__ . '/Livewire';
        $baseNamespace = 'Platform\\MedicalDevices\\Livewire';
        $prefix = 'medical-devices';

        if (!is_dir($basePath)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basePath));

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $relativePath = str_replace($basePath . DIRECTORY_SEPARATOR, '', $file->getPathname());
            $class = $baseNamespace . '\\' . str_replace(['/', '.php'], ['\\', ''], $relativePath);
            if (!class_exists($class)) {
                continue;
            }
            $alias = $prefix . '.' . str_replace(['\\', '/'], '.', Str::kebab(str_replace('.php', '', $relativePath)));
            Livewire::component($alias, $class);
        }
    }
}
