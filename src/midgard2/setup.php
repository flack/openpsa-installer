<?php
/**
 * @package openpsa.installer
 * @author CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @copyright CONTENT CONTROL http://www.contentcontrol-berlin.de/
 * @license http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public License
 */

namespace openpsa\installer\midgard2;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\ConsoleOutput;
use openpsa\installer\setup as helper;

/**
 * Sets up a mgd2 configuration and DB
 *
 * @package openpsa.installer
 */
#[AsCommand(name: 'midgard2:setup', description: 'Prepare Midgard2 database and project directory')]
class setup extends Command
{
    /**
     * The root package path
     */
    private ?string $basepath = null;

    public static function install(string $basepath, string $dbtype = 'MySQL') : int
    {
        helper::prepare_project_directory($basepath);
        $app = new Application;
        $app->addCommands([new self]);

        $args = [
            'command' => 'midgard2:setup',
            '--dbtype' => $dbtype
        ];
        $command = $app->find('midgard2:setup');
        $command->set_basepath($basepath);

        return $command->run(new ArrayInput($args), new ConsoleOutput);
    }

    public function set_basepath(string $basepath) : void
    {
        $this->basepath = $basepath;
    }

    protected function configure() : void
    {
        $this->addArgument('config', InputArgument::OPTIONAL, 'Full path to Midgard2 config file')
            ->addOption('dbtype', null, InputOption::VALUE_REQUIRED, 'DB type', 'MySQL')
            ->addOption('write-config', null, InputOption::VALUE_NONE, 'Write a newly created config to $HOME/.midgard2/conf.d and link it to config/midgard2.ini');
    }

    protected function execute(InputInterface $input, OutputInterface $output) : int
    {
        if (empty($this->basepath)) {
            $this->basepath = realpath('./');
        }

        $setup = new helper($input, $output, $this->basepath, $this->getHelper('question'));
        $setup->prepare_config();
        $setup->prepare_storage();

        return 0;
    }
}
