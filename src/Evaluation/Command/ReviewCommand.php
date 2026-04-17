<?php declare(strict_types=1);

namespace App\Evaluation\Command;

use App\Entity\EvaluationExecution;
use App\Evaluation\CosineSimilarity;
use App\Evaluation\EvaluationHarness;
use App\Entity\EvaluationRun;
use App\Evaluation\SemanticTextVectorizer;
use App\Evaluation\TextSimilarity;
use Doctrine\ORM\EntityManagerInterface;
use Phpml\FeatureExtraction\TokenCountVectorizer;
use Phpml\Tokenization\WhitespaceTokenizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use function PHPUnit\Framework\stringContains;

#[AsCommand(
    name: 'masdr3a:review:math',
    description: 'Reviews Math experiments.',
)]
final class ReviewCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SemanticTextVectorizer $vectorizer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('experiment', null, InputOption::VALUE_REQUIRED, 'Experiment type.', 'baseline')
            ->addOption('workflow', null, InputOption::VALUE_REQUIRED, 'Workflow to execute.', 'all');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $experiment = (string) $input->getOption('experiment');
        $workflow = (string) $input->getOption('workflow');

        $io->title('Reviewing Math Experiments');

        /** @var EvaluationExecution[] $evaluationExecution */
        $evaluationExecution = $this->entityManager->getRepository(EvaluationExecution::class)->findBy([
            'workflow' => $workflow
        ]);

        $correctValueIsIncluded = [];

        $responses = [];

        $x = 0;
        foreach ($evaluationExecution as $execution) {
            $artifact = $execution->getArtifactSummary();

            $artifacts = $artifact['artifacts'];

            if ($workflow === 'math') {
                $correctValueIsIncluded[] = str_contains($artifacts, '3000');
            }

            if ($workflow === 'email_news') {
                $artifacts = $artifact['email_log_excerpt'] ?? "";
                if (str_contains(json_encode($artifacts), 'fabian@example.com')) {
                    $correctValueIsIncluded[] = 1;
                }
            }

            $responseArtifact = array_last($artifacts);

            $responses[] = $responseArtifact;

            $io->info("Execution: " . ++$x);
            $io->writeln($responseArtifact);

        }

        $multipleSimilarity = $this->vectorizer->multipleSimilarity($responses);

        $io->writeln("Multiple Similarity: " . $multipleSimilarity);
        $io->writeln("Correct Value is Included: " . count($correctValueIsIncluded));


        return Command::SUCCESS;
    }

}
