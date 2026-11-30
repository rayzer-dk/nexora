<?php

declare(strict_types=1);

namespace Commerce\Modules\ImportExport\Console;

use Commerce\Modules\ImportExport\Application\CatalogImportQueue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'commerce:import:catalog', description: 'Process queued catalog imports in bounded batches.')]
final class CatalogImportCommand extends Command
{
    public function __construct(private readonly CatalogImportQueue $queue)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('rows=%d', $this->queue->run()));
        return Command::SUCCESS;
    }
}
