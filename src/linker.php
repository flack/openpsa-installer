<?php
/**
 * @package openpsa.installer
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public License
 */

namespace openpsa\installer;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Question\Question;

/**
 * Link management service
 *
 * @package openpsa.installer
 */
class linker
{
    private const THEMES_DIR = '/themes';
    private const SCHEMAS_DIR = '/schemas';
    private const STATIC_DIR = '/static';

    private string $schema_location = '/usr/share/midgard2/schema/';

    private ?string $readonly_behavior = null;

    /**
     * Whether existing files, directories or foreign links in place of a link should be removed
     */
    private bool $overwrite = false;

    private readonly string $basepath;

    private array $links = [];

    private InputInterface $input;
    private OutputInterface $output;
    private QuestionHelper $dialog;

    /**
     * @param string $basepath The root package path
     */
    public function __construct(string $basepath, InputInterface $input, OutputInterface $output, QuestionHelper $dialog)
    {
        $this->basepath = $basepath;
        $this->input = $input;
        $this->output = $output;
        $this->dialog = $dialog;

        $this->set_schema_location($this->prepare_dir('var/schemas') . '/');
    }

    public function get_links(string $repo_dir) : array
    {
        $this->links = [];
        $this->get_static_links($repo_dir);
        $this->get_theme_links($repo_dir);
        $this->get_schema_links($repo_dir);
        return $this->links;
    }

    /**
     * Package installation routine
     */
    public function install(string $path) : void
    {
        foreach ($this->get_links($path) as $linkdata) {
            $this->link($linkdata['target'], $linkdata['linkname'], $linkdata['target_path']);
        }
    }

    /**
     * Package uninstallation routine
     */
    public function uninstall(string $path) : void
    {
        foreach ($this->get_links($path) as $linkdata) {
            $this->unlink($linkdata['linkname']);
        }
    }

    /**
     * Package update routine
     *
     * @param array $oldlinks Existing links from the former package version
     */
    public function update(string $path, array $oldlinks) : void
    {
        foreach ($oldlinks as $linkdata) {
            $target_path = $linkdata['target_path'] ?: realpath($linkdata['target']);
            if (!file_exists($target_path)) {
                $this->unlink($linkdata['linkname']);
            }
        }
        $this->install($path);
    }

    public function set_schema_location(string $path) : void
    {
        $this->schema_location = $path;
    }

    public function set_overwrite(bool $overwrite) : void
    {
        $this->overwrite = $overwrite;
    }

    public function unlink(string $linkname) : void
    {
        if (is_link($linkname)) {
            $this->output->writeln('Removing link <info>' . $linkname . '</info>');
            @unlink($linkname);
        }
    }

    public function link(string $target, string $linkname, ?string $target_path = null) : void
    {
        if (null === $target_path) {
            $target_path = $target;
        }
        $target_path = realpath($target_path);

        if (!file_exists($target_path)) {
            throw new \Exception('Cannot link to nonexistent path ' . $target);
        }

        if (is_link($linkname)) {
            if (!file_exists(realpath($linkname))) {
                $this->output->writeln('Link in <info>' . basename($target) . '</info> points to nonexistent path, removing');
                @unlink($linkname);
            } elseif (realpath($linkname) === $target_path) {
                return;
            } elseif ($this->overwrite) {
                $this->output->writeln('Removing link <info>' . $linkname . '</info> to <comment>' . realpath($linkname) . '</comment>');
                $this->remove($linkname);
            } else {
                if (md5_file(realpath($linkname)) !== md5_file($target_path)) {
                    $this->output->writeln('Skipping <info>' . basename($target) . '</info>: Found Link in <info>' . dirname($linkname) . '</info> to <comment>' . realpath($linkname) . '</comment>');
                }
                return;
            }
        } elseif (file_exists($linkname)) {
            $type = is_dir($linkname) ? 'directory' : 'file';
            if ($this->overwrite) {
                $this->output->writeln('Removing existing ' . $type . ' <info>' . $linkname . '</info>');
                $this->remove($linkname);
            } else {
                if (   is_dir($linkname)
                    || is_dir($target_path)
                    || md5_file($linkname) !== md5_file($target_path)) {
                    $this->output->writeln('Skipping <info>' . basename($target) . '</info>: Found existing ' . $type . ' in <comment>' . dirname($linkname) . '</comment>');
                }
                return;
            }
        }

        if (!is_writeable(dirname($linkname))) {
            if ($this->readonly_behavior === null) {
                $this->output->writeln('Directory <info>' . dirname($linkname) . '</info> is not writeable.');
                $reply = $this->dialog->ask($this->input, $this->output, new Question('<question>Please choose:</question> [<comment>(S)udo</comment>, (I)gnore, (A)bort] '));
                $this->readonly_behavior = strtolower(trim($reply));
            }
            switch ($this->readonly_behavior) {
                case 'a':
                    throw new \Exception('Aborted by user command');
                case 'i':
                    $this->output->writeln('<info>Skipped linking ' . basename($linkname) . ' to ' . dirname($linkname) . '</info>');
                    return;
                case '':
                case 's':
                    exec('sudo ln -s ' . escapeshellarg($target) . ' ' . escapeshellarg($linkname), $output, $return);
                    if ($return !== 0) {
                        throw new \Exception('Failed to link ' . basename($linkname) . ' to ' . dirname($linkname));
                    }
                    break;
                default:
                    throw new \Exception('Invalid input');
            }
        } else {
            if (!@symlink($target, $linkname)) {
                $error = error_get_last();
                throw new \Exception('could not link ' . $target . ' to ' . $linkname . ': ' . $error['message']);
            }
        }
        $this->output->writeln('Linked <info>' . $target . '</info> to <comment>' . $linkname . '</comment>', OutputInterface::VERBOSITY_VERBOSE);
    }

    public function remove_dangling_links() : void
    {
        $to_check = [
            $this->basepath . '/web/midcom-static',
            $this->basepath . '/var/themes',
            $this->schema_location
        ];
        foreach ($to_check as $path) {
            foreach (glob(rtrim($path, '/') . '/*') ?: [] as $child) {
                if (is_link($child) && !file_exists($child)) {
                    $this->unlink($child);
                }
            }
        }
    }

    private function get_static_links(string $repo_dir) : void
    {
        $dirs = glob($repo_dir . self::STATIC_DIR . '/*', GLOB_ONLYDIR);
        if ($dirs) {
            $static_basedir = $this->prepare_dir('web/midcom-static');
            foreach ($dirs as $dir) {
                $this->add_link($dir, $static_basedir . '/' . basename($dir));
            }
        }
    }

    private function get_theme_links(string $repo_dir) : void
    {
        $themes = glob($repo_dir . self::THEMES_DIR . '/*', GLOB_ONLYDIR);
        if ($themes) {
            $static_basedir = $this->prepare_dir('web/midcom-static');
            $themes_dir = $this->prepare_dir('var/themes');
            foreach ($themes as $theme) {
                $this->add_link($theme, $themes_dir . '/' . basename($theme));
                if (is_dir($theme . '/static')) {
                    $this->add_link($theme . '/static', $static_basedir . '/' . basename($theme));
                }
            }
        }
    }

    private function get_schema_links(string $repo_dir) : void
    {
        foreach (glob($repo_dir . self::SCHEMAS_DIR . '/*.xml') ?: [] as $file) {
            if (is_file($file)) {
                $this->add_link(realpath($file), $this->schema_location . basename($file));
            }
        }
    }

    private function add_link(string $target_path, string $linkname) : void
    {
        $this->links[] = [
            'target' => Path::makeRelative($target_path, dirname($linkname)),
            'linkname' => $linkname,
            'target_path' => $target_path
        ];
    }

    private function remove(string $path) : void
    {
        (new Filesystem)->remove($path);
    }

    private function prepare_dir(string $dir) : string
    {
        $path = $this->basepath . '/' . $dir;
        (new Filesystem)->mkdir($path);
        return $path;
    }
}
