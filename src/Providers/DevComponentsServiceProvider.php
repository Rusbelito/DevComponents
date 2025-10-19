<?php

namespace Rusbelito\DevComponents\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Rusbelito\DevComponents\View\Components\Hola;
use Rusbelito\DevComponents\View\Components\Ejemplo\Claro;

class DevComponentsServiceProvider extends ServiceProvider
{
    /**
     * Registra los servicios del paquete.
     */
    public function register(): void
    {
        // Registrar el compilador personalizado
        $this->app->singleton('rusbelito.compiler', function ($app) {
            return new DevTagCompiler(
                $app['blade.compiler']->getClassComponentAliases(),
                $app['blade.compiler']->getClassComponentNamespaces(),
                $app['blade.compiler']
            );
        });
    }

    /**
     * Realiza las acciones de "boot" necesarias para el paquete.
     */
    public function boot(): void
    {
        // Cargar vistas del paquete con namespace 'rusbelito'
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'rusbelito');

        // IMPORTANTE: Registrar componentes ANTES del compilador
        $this->registerComponentNamespace();

        // Configurar compilador personalizado DESPUÉS de registrar componentes
        $this->setupCustomCompiler();

        // Publicar recursos
        $this->publishAssets();
    }

    /**
     * Registra el namespace 'rusbelito' para componentes.
     * 
     * Orden de búsqueda para <x-rusbelito.alert /> y <rusbelito::alert />:
     * 1. App\View\Components\Rusbelito\Alert::class (publicada por usuario)
     * 2. Rusbelito\DevComponents\View\Components\Alert::class (del paquete)
     * 3. resources/views/components/rusbelito/alert.blade.php (blade publicada)
     * 4. vendor/.../resources/views/components/alert.blade.php (blade del paquete)
     */
    protected function registerComponentNamespace(): void
    {
        // Registrar namespace del paquete para clases de componentes
        // Esto maneja los casos 1 y 2 automáticamente
        Blade::componentNamespace('Rusbelito\\DevComponents\\View\\Components', 'rusbelito');
        
        // Extender el compilador para que busque también en las vistas del paquete (caso 4)
        // Solo se usará si no existe clase ni vista publicada
        $this->extendComponentFinder();
    }
    
    /**
     * Extiende el compilador de componentes para buscar en las vistas del paquete
     */
    protected function extendComponentFinder(): void
    {
        // Obtener el compilador de Blade
        $blade = app('blade.compiler');
        
        // Guardar el método original componentClass
        $originalComponentClass = function ($component) use ($blade) {
            try {
                // Intentar con el método original de Laravel
                // Esto buscará en orden: App\View\Components, namespace registrado, vistas publicadas
                return $blade->componentClass($component);
            } catch (\InvalidArgumentException $e) {
                // Si no encuentra, intentar con vista del paquete
                if (str_starts_with($component, 'rusbelito.')) {
                    $componentName = substr($component, strlen('rusbelito.'));
                    $packageView = "rusbelito::components.{$componentName}";
                    
                    // Verificar si existe la vista del paquete
                    if (view()->exists($packageView)) {
                        // Retornar null para indicar que es una vista anónima
                        return null;
                    }
                }
                
                // Si tampoco existe en el paquete, lanzar el error original
                throw $e;
            }
        };
        
        // No podemos sobrescribir fácilmente el método, así que registramos 
        // las vistas del paquete como fallback
        $this->registerPackageViewsAsFallback();
    }
    
    /**
     * Registra las vistas del paquete como fallback
     */
    protected function registerPackageViewsAsFallback(): void
    {
        $path = __DIR__ . '/../resources/views/components';
        
        if (!File::exists($path)) {
            return;
        }

        $files = File::allFiles($path);

        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && str_ends_with($file->getFilename(), '.blade.php')) {
                $relativePath = $file->getRelativePathname();
                $componentName = str_replace(['/', '\\', '.blade.php'], ['.', '.', ''], $relativePath);
                
                // Solo registrar si NO existe:
                // 1. Clase en App\View\Components\Rusbelito
                // 2. Clase en el paquete
                // 3. Vista publicada
                
                $appClass = "App\\View\\Components\\Rusbelito\\" . str_replace('.', '\\', ucfirst($componentName));
                $packageClass = "Rusbelito\\DevComponents\\View\\Components\\" . str_replace('.', '\\', ucfirst($componentName));
                $publishedView = "components.rusbelito.{$componentName}";
                
                // Solo registrar si ninguna de las opciones anteriores existe
                if (!class_exists($appClass) && !class_exists($packageClass) && !view()->exists($publishedView)) {
                    $packageView = "rusbelito::components.{$componentName}";
                    Blade::component($packageView, "rusbelito.{$componentName}");
                }
            }
        }
    }

    /**
     * Configura el compilador personalizado para las etiquetas <rusbelito::*>.
     */
    protected function setupCustomCompiler(): void
    {
        $compiler = app('rusbelito.compiler');

        // Agregar el precompilador personalizado antes de compilar Blade
        app('blade.compiler')->precompiler(function (string $value) use ($compiler) {
            return $compiler->compile($value);
        });
    }

    /**
     * Publica los recursos del paquete.
     */
    protected function publishAssets(): void
    {
        // Publicar componentes (vistas) a la ubicación estándar de Laravel
        // Esto permite: resources/views/components/rusbelito/alert.blade.php
        $this->publishes([
            __DIR__ . '/../resources/views/components' => resource_path('views/components/rusbelito'),
        ], 'rusbelito-components');

        // Publicar todas las vistas del paquete al directorio vendor
        // Esto permite: resources/views/vendor/rusbelito/components/alert.blade.php
        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/rusbelito'),
        ], 'rusbelito-views');

        // Publicar clases de componentes a la carpeta de la app
        // Esto permite: App\View\Components\Rusbelito\Alert::class
        $this->publishes([
            __DIR__ . '/../View/Components' => app_path('View/Components/Rusbelito'),
        ], 'rusbelito-component-classes');
    }

    /**
     * Obtiene los servicios proporcionados por el proveedor.
     */
    public function provides(): array
    {
        return ['rusbelito.compiler'];
    }
}