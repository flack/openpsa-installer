<?php
namespace openpsa\installer;

use Composer\Composer;
use Composer\IO\IOInterface;
use Composer\Plugin\PluginInterface;

class plugin implements PluginInterface
{
    public function activate(Composer $composer, IOInterface $io) : void
    {
        // Load all classes used during a Composer run now, so that if this package
        // is updated in the same run, old (in-memory) and new (on-disk) code don't get mixed
        foreach ([installer::class, linker::class, projectdir::class] as $class) {
            class_exists($class);
        }

        $installer = new installer($io, $composer);
        $composer->getInstallationManager()->addInstaller($installer);
    }

    public function deactivate(Composer $composer, IOInterface $io) : void
    {
        $installer = new installer($io, $composer);
        $composer->getInstallationManager()->removeInstaller($installer);
    }

    public function uninstall(Composer $composer, IOInterface $io) : void
    {
        // maybe remove symlinks here?
    }
}
