<?php
/**
 * @package openpsa.installer
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public License
 */

namespace openpsa\installer;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Helpers for the root package directory
 *
 * @package openpsa.installer
 */
class projectdir
{
    /**
     * Resolves the root package path, defaulting to the current directory
     */
    public static function get_basepath(?string $basepath = null) : string
    {
        $basepath ??= './';
        $resolved = realpath($basepath);
        if ($resolved === false || !is_dir($resolved)) {
            throw new \InvalidArgumentException('Base path ' . $basepath . ' is not a directory');
        }
        return $resolved;
    }

    public static function prepare(string $basedir) : void
    {
        $fs = new Filesystem;
        $fs->mkdir($basedir . '/config');
        $fs->mkdir($basedir . '/var/cache');
        $fs->mkdir($basedir . '/var/rcs');
        $fs->mkdir($basedir . '/var/blobs');
        $fs->mkdir($basedir . '/var/log');
        $fs->mkdir($basedir . '/var/themes');
    }
}
