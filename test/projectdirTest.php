<?php
/**
 * @package openpsa.installer
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public License
 */

use openpsa\installer\projectdir;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the project directory helpers
 *
 * @package openpsa.installer
 */
class projectdirTest extends TestCase
{
    private string $basedir;

    protected function setUp() : void
    {
        $this->basedir = realpath(__DIR__) . DIRECTORY_SEPARATOR . 'test-basedir-' . uniqid();
        mkdir($this->basedir);
    }

    protected function tearDown() : void
    {
        (new Symfony\Component\Filesystem\Filesystem)->remove($this->basedir);
    }

    public function testGet_basepath_defaults_to_cwd()
    {
        $this->assertSame(realpath('./'), projectdir::get_basepath());
    }

    public function testGet_basepath_resolves_relative_path()
    {
        $relative = 'test' . DIRECTORY_SEPARATOR . basename($this->basedir) . DIRECTORY_SEPARATOR . '..';
        $cwd = getcwd();
        chdir(dirname(__DIR__));
        try {
            $this->assertSame(realpath(__DIR__), projectdir::get_basepath($relative));
        } finally {
            chdir($cwd);
        }
    }

    public function testGet_basepath_rejects_missing_dir()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is not a directory');
        projectdir::get_basepath($this->basedir . '/missing');
    }

    public function testGet_basepath_rejects_file()
    {
        touch($this->basedir . '/file');
        $this->expectException(\InvalidArgumentException::class);
        projectdir::get_basepath($this->basedir . '/file');
    }

    public function testPrepare()
    {
        projectdir::prepare($this->basedir);

        foreach (['config', 'var/cache', 'var/rcs', 'var/blobs', 'var/log', 'var/themes'] as $dir) {
            $this->assertDirectoryExists($this->basedir . '/' . $dir);
        }
    }
}
