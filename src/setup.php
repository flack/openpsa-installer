<?php
/**
 * @package openpsa.installer
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public License
 */

namespace openpsa\installer;

use midgard\portable\api\config;
use midgard\portable\driver;
use midgard\portable\storage\connection;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Setup for midgard-portable
 *
 * @package openpsa.installer
 */
class setup
{
    private InputInterface $input;

    private OutputInterface $output;

    /**
     * The root package path
     */
    private string $basepath;

    private QuestionHelper $dialog;

    private ?config $config = null;

    public function __construct(InputInterface $input, OutputInterface $output, string $basepath, QuestionHelper $dialog)
    {
        $this->input = $input;
        $this->output = $output;
        $this->basepath = $basepath;
        $this->dialog = $dialog;
    }

    private function determine_config_path() : ?string
    {
        $config_file = $this->input->getArgument('config');
        if (   $config_file
            && (   !file_exists($config_file)
                || !is_file($config_file))) {
            //The working theory here is that input was a filename, rather than a path
            $prefix = getenv('HOME') . '/.midgard2/conf.d/';
            if (!file_exists($prefix . $config_file)) {
                $this->output->writeln("Configuration file <info>" . $config_file . "</info> not found.");
                return null;
            }
            $config_file = $prefix . $config_file;
        } else {
            $config_file = $this->basepath . "/config/midgard2.ini";
        }
        return $config_file;
    }

    public function prepare_config() : config
    {
        $this->config = $this->load_config();
        return $this->config;
    }

    public function load_config() : config
    {
        $config_file = $this->determine_config_path();
        // no config so far...
        if (!$config_file || !file_exists($config_file)) {
            return $this->create_config();
        }

        $this->output->writeln('Using config file found at <info>' . $config_file . '</info>');

        $config = new config;
        if (!$config->read_file_at_path($config_file)) {
            throw new \Exception('Could not read config file ' . $config_file);
        }
        return $config;
    }

    public function create_config() : config
    {
        $project_name = $this->input->getArgument('config');
        if (!$project_name) {
            $project_name = basename($this->basepath);
            // unittests
            if ($project_name == "__output") {
                $project_name = basename(dirname($this->basepath, 2)) . "_test";
            }
        }

        $dbtype = $this->input->getOption('dbtype');
        if (empty($dbtype)) {
            $dbtype = $this->choose('DB type:', ['MySQL', 'SQLite']);
        }

        // Create a config file
        $config = new config;
        $config->dbtype = $dbtype;

        if ($config->dbtype == 'MySQL') {
            $config->dbuser = $this->ask('DB username:', $project_name);
            $config->dbpass = $this->ask_hidden('DB password:');
            $config->database = $this->ask('DB name:', $project_name);
        } elseif ($config->dbtype == 'SQLite') {
            $config->dbdir = $this->basepath . '/var';
            $config->database = $project_name;
        } else {
            throw new \Exception('Unsupported DB type ' . $config->dbtype);
        }

        $config->blobdir = $this->basepath . '/var/blobs';
        $config->sharedir = $this->basepath . '/var/schemas';
        $config->vardir = $this->basepath . '/var';
        $config->cachedir = $this->basepath . '/var/cache';
        $config->logfilename = $this->basepath . '/var/log/midgard.log';
        $config->loglevel = 'warn';

        if ($this->input->getOption('write-config')) {
            $this->save_config($config, $project_name);
        }
        return $config;
    }

    private function save_config(config $config, string $project_name)
    {
        $target_path = getenv('HOME') . '/.midgard2/conf.d/' . $project_name;

        if (!$config->save_file($project_name, true)) {
            throw new \Exception("Failed to save config file " . $target_path);
        }

        try {
            $linker = new linker($this->basepath, $this->input, $this->output, $this->dialog);
            $linker->link($target_path, $this->basepath . '/config/midgard2.ini');
            $this->output->writeln("Configuration file <info>" . $target_path . "</info> created.");
        } catch (\Exception $e) {
            // For some strange reason, this happens in Travis. But the config was created successfully
            // (according to save_file()'s return value anyways), and the link is not essential,
            // so we print an error and continue
            $this->output->writeln("Configuration file <info>" . $project_name . "</info> was successfully created, but could not be linked: <error>" . $e->getMessage() . "</error>");
        }
        return $config;
    }

    private function prepare_connection(bool $autostart = true) : void
    {
        connection::set_autostart($autostart);
        if (   file_exists($this->basepath . '/config/midgard-portable.inc.php')
            && $this->confirm('Use existing configuration file <info>midgard-portable.inc.php</info> ?')) {
            include $this->basepath . '/config/midgard-portable.inc.php';
            return;
        }
        $schema_dirs = [
            $this->basepath . '/var/schemas/',
        ];

        $driver = new driver($schema_dirs, $this->basepath . '/var', '');

        $db_config = [
            'dbname' => $this->config->database,
            'user' => $this->config->dbuser,
            'password' => $this->config->dbpass,
            'host' => 'localhost',
            'driver' => ( ($this->config->dbtype == 'MySQL') ? "pdo_mysql" : "pdo_sqlite" )
        ];

        connection::initialize($driver, $db_config);
    }

    public function prepare_storage() : void
    {
        if (is_null($this->config)) {
            throw new \Exception("No config loaded");
        }

        $this->prepare_connection(false);

        $midgard = \midgard_connection::get_instance();
        $this->output->writeln('Preparing <info>' . $this->config->dbtype . '</info> storage');

        if (!$this->config->create_blobdir()) {
            throw new \Exception("Failed to create file attachment storage directory to {$this->config->blobdir}:" . $midgard->get_error_string());
        }

        $input = new ArrayInput(['command' => 'schema']);
        // midgard-portable moved the command to a new namespace after 1.10
        $class = class_exists(\midgard\portable\console\command\schema::class)
            ? \midgard\portable\console\command\schema::class
            : \midgard\portable\command\schema::class;
        $schema = new $class;
        $schema->connected = true;
        $console = new Application;
        $console->setAutoExit(false);
        $console->addCommands([$schema]);
        $console->run($input, $this->output);
    }

    private function ask(string $question, ?string $default = null) : ?string
    {
        return $this->_ask(new Question('<question>' . $question . '</question>', $default));
    }

    private function ask_hidden(string $question) : ?string
    {
        $question = new Question('<question>' . $question . '</question>');
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        return $this->_ask($question);
    }

    private function confirm(string $question, bool $default = true) : bool
    {
        return $this->_ask(new ConfirmationQuestion('<question>' . $question . '</question>', $default));
    }

    private function choose(string $question, array $choices) : string
    {
        return $this->_ask(new ChoiceQuestion('<question>' . $question . '</question>', $choices, 0));
    }

    private function _ask(Question $question) : mixed
    {
        return $this->dialog->ask($this->input, $this->output, $question);
    }

    public static function prepare_project_directory(string $basedir) : void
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
