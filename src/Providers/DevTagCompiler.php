<?php

namespace Rusbelito\DevComponents\Providers;

use Illuminate\View\Compilers\ComponentTagCompiler;

class DevTagCompiler extends ComponentTagCompiler
{
    public function compile(string $value)
    {
        $value = $this->compileDynamicTags($value);
        $value = $this->compileOpeningTags($value);
        $value = $this->compileSelfClosingTags($value);
        $value = $this->compileClosingTags($value);

        return $value;
    }

    /**
     * Convierte <rusbelito :component="alert" /> a <rusbelito::alert />
     */
    protected function compileDynamicTags(string $value)
    {
        // Regex para capturar etiquetas <rusbelito ...> con atributo :component
        // Captura tanto <rusbelito :component="..."> como <rusbelito :component="..." />
        $pattern = '/<rusbelito\s+([^>]*?)(\s*\/)?>/';

        return preg_replace_callback($pattern, function ($matches) {
            // Buscar el valor de :component="'nombre'" o :component='nombre' o :component="nombre"
            $componentPattern = '/:component\s*=\s*[\'"]([^\'"]+)[\'"]/';

            if (preg_match($componentPattern, $matches[1], $result)) {
                $componentName = $result[1];

                // Eliminar el atributo :component de los demás atributos
                $attributes = preg_replace($componentPattern, '', $matches[1]);

                // Limpiar espacios extra
                $attributes = trim(preg_replace('/\s+/', ' ', $attributes));

                // Detectar si es auto-cerrada
                $selfClosing = !empty($matches[2]) ? ' /' : '';

                // Retornar la etiqueta transformada: <rusbelito::nombre atributos>
                return '<rusbelito::' . $componentName . ($attributes ? ' ' . $attributes : '') . $selfClosing . '>';
            }

            // Si no hay :component, devolver la etiqueta original
            return $matches[0];
        }, $value);
    }

    /**
     * Compila etiquetas de apertura <rusbelito::alert>
     * 
     * Orden de búsqueda:
     * 1. App\View\Components\Rusbelito\Alert::class (clase publicada)
     * 2. Rusbelito\DevComponents\View\Components\Alert::class (clase del paquete)
     * 3. resources/views/components/rusbelito/alert.blade.php (blade publicada)
     * 4. vendor\rusbelito\dev-components\src\resources\views\components\alert.blade.php (blade del paquete)
     */
    protected function compileOpeningTags(string $value)
    {
        $pattern = "/
            <
                \s*
                rusbelito\:\:([\w\-\.]*)
                (?<attributes>
                    (?:
                        \s+
                        (?:
                            (?:
                                @(?:class)(\( (?: (?>[^()]+) | (?-1) )* \))
                            )
                            |
                            (?:
                                @(?:style)(\( (?: (?>[^()]+) | (?-1) )* \))
                            )
                            |
                            (?:
                                \{\{\s*\\\$attributes(?:[^}]+?)?\s*\}\}
                            )
                            |
                            (?:
                                (\:\\\$)(\w+)
                            )
                            |
                            (?:
                                [\w\-:.@%]+
                                (
                                    =
                                    (?:
                                        \\\"[^\\\"]*\\\"
                                        |
                                        \'[^\']*\'
                                        |
                                        [^\'\\\"=<>]+
                                    )
                                )?
                            )
                        )
                    )*
                    \s*
                )
                (?<![\/=\-])
            >
        /x";

        return preg_replace_callback($pattern, function (array $matches) {
            $this->boundAttributes = [];
            $attributes = $this->getAttributesFromAttributeString($matches['attributes']);
            
            $componentName = $matches[1];
            $viewName = str_replace('.', '.', $componentName);

            // Resolver el componente usando la lógica de búsqueda
            return $this->resolveAndCompileComponent($viewName, $attributes, false);
        }, $value);
    }
    
    /**
     * Encuentra una clase de componente si existe
     */
    protected function findClassComponent(string $component)
    {
        try {
            return $this->componentClass($component);
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }

    /**
     * Compila etiquetas auto-cerradas <rusbelito::alert />
     * 
     * Orden de búsqueda:
     * 1. App\View\Components\Rusbelito\Alert::class (clase publicada)
     * 2. Rusbelito\DevComponents\View\Components\Alert::class (clase del paquete)
     * 3. resources/views/components/rusbelito/alert.blade.php (blade publicada)
     * 4. vendor\rusbelito\dev-components\src\resources\views\components\alert.blade.php (blade del paquete)
     */
    protected function compileSelfClosingTags(string $value)
    {
        $pattern = "/
            <
                \s*
                rusbelito\:\:([\w\-\.]*)
                \s*
                (?<attributes>
                    (?:
                        \s+
                        (?:
                            (?:
                                @(?:class)(\( (?: (?>[^()]+) | (?-1) )* \))
                            )
                            |
                            (?:
                                @(?:style)(\( (?: (?>[^()]+) | (?-1) )* \))
                            )
                            |
                            (?:
                                \{\{\s*\\\$attributes(?:[^}]+?)?\s*\}\}
                            )
                            |
                            (?:
                                (\:\\\$)(\w+)
                            )
                            |
                            (?:
                                [\w\-:.@%]+
                                (
                                    =
                                    (?:
                                        \\\"[^\\\"]*\\\"
                                        |
                                        \'[^\']*\'
                                        |
                                        [^\'\\\"=<>]+
                                    )
                                )?
                            )
                        )
                    )*
                    \s*
                )
            \/>
        /x";

        return preg_replace_callback($pattern, function (array $matches) {
            $this->boundAttributes = [];
            $attributes = $this->getAttributesFromAttributeString($matches['attributes']);
            
            $componentName = $matches[1];
            $viewName = str_replace('.', '.', $componentName);

            // Manejar slots si existen
            if (isset($attributes['slot'])) {
                $slot = $attributes['slot'];
                unset($attributes['slot']);
                
                $compiled = $this->resolveAndCompileComponent($viewName, $attributes, true);
                return '@slot(' . $slot . ') ' . $compiled . ' @endslot';
            }

            // Resolver y compilar el componente
            return $this->resolveAndCompileComponent($viewName, $attributes, true);
        }, $value);
    }
    
    /**
     * Resuelve y compila el componente
     * 
     * Usa el prefijo rusbelito. que Laravel resolverá automáticamente en:
     * 1. App\View\Components\Rusbelito\Alert::class (clase publicada)
     * 2. Rusbelito\DevComponents\View\Components\Alert::class (clase del paquete)
     * 3. resources/views/components/rusbelito/alert.blade.php (vista publicada)
     * 
     * Si ninguna existe, Laravel lanzará error indicando que no se encuentra el componente
     */
    protected function resolveAndCompileComponent(string $viewName, array $attributes, bool $selfClosing = false)
    {
        $endComponent = $selfClosing ? "\n@endComponentClass##END-COMPONENT-CLASS##" : '';
        
        // Usar rusbelito. para permitir que Laravel busque automáticamente
        return $this->componentString('rusbelito.' . $viewName, $attributes) . $endComponent;
    }
    
    /**
     * Compila una vista del paquete directamente
     */
    protected function compilePackageView(string $view, array $attributes)
    {
        $attributesString = '';
        
        if (!empty($attributes)) {
            $attributesString = ', ' . $this->attributesToString($attributes);
        }
        
        return "##BEGIN-COMPONENT-CLASS##@component('{$view}'{$attributesString})";
    }
    
    /**
     * Resuelve el string del componente en el orden correcto de búsqueda
     * (Mantenido por compatibilidad, pero ya no se usa)
     */
    protected function resolveComponentString(string $viewName)
    {
        // 1 y 2: Verificar si existe clase de componente
        $componentClass = $this->findClassComponent('rusbelito.' . $viewName);
        
        if ($componentClass) {
            return 'rusbelito.' . $viewName;
        }
        
        // 3: Vista publicada
        if (view()->exists('components.rusbelito.' . $viewName)) {
            return 'rusbelito.' . $viewName;
        }
        
        // 4: Vista del paquete
        if (view()->exists('rusbelito::components.' . $viewName)) {
            return 'rusbelito::components.' . $viewName;
        }
        
        // Por defecto, usar el namespace estándar
        return 'rusbelito.' . $viewName;
    }

    /**
     * Compila etiquetas de cierre </rusbelito::alert>
     */
    protected function compileClosingTags(string $value)
    {
        return preg_replace("/<\/rusbelito\:\:\s*([^>]*)>/", ' @endComponentClass##END-COMPONENT-CLASS##', $value);
    }

    public function getClassComponentAliases()
    {
        return $this->aliases;
    }

    public function renameAliases(string $oldName)
    {
        unset($this->aliases[$oldName]);
    }
}