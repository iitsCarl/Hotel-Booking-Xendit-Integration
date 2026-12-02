<?php

namespace DevCarl\Common\Core\Extensions;

/**
 * Base class of every extension entry point (extensions/{name}/src/Extension.php).
 */
abstract class Extension
{
    /** @var ExtensionManifest */
    protected $manifest;

    final public function __construct(ExtensionManifest $manifest)
    {
        $this->manifest = $manifest;
    }

    public function getManifest(): ExtensionManifest
    {
        return $this->manifest;
    }

    /**
     * Declare the routes and handlers of the extension. Called on every request
     * where the extension is loaded, so it must stay free of side effects; an
     * exception prevents the extension from loading.
     */
    public function register(ExtensionRegistry $registry): void
    {
    }
}
