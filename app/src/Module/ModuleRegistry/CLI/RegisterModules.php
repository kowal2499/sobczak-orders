<?php

namespace App\Module\ModuleRegistry\CLI;

use App\Module\Authorization\Entity\AuthGrant;
use App\Module\Authorization\Entity\AuthRoleGrantValue;
use App\Module\Authorization\Entity\AuthUserGrantValue;
use App\Module\Authorization\Repository\AuthGrantRepository;
use App\Module\Authorization\Repository\AuthUserGrantValueRepository;
use App\Module\Authorization\Repository\Interface\AuthRoleGrantValueRepositoryInterface;
use App\Module\Authorization\Service\AuthCacheService;
use App\Module\Authorization\ValueObject\GrantOption;
use App\Module\Authorization\ValueObject\GrantOptionsCollection;
use App\Module\Authorization\ValueObject\GrantType;
use App\Module\ModuleRegistry\Entity\Module;
use App\Module\ModuleRegistry\Repository\ModuleRepository;
use App\Service\ModuleConfigurationLoader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:module:register', description: 'Register modules defined in YAML file')]
class RegisterModules extends Command
{
    public function __construct(
        private readonly ModuleConfigurationLoader $configurationLoader,
        private readonly ModuleRepository $moduleRepository,
        private readonly AuthGrantRepository $grantRepository,
        private readonly AuthRoleGrantValueRepositoryInterface $authRoleGrantValueRepository,
        private readonly AuthUserGrantValueRepository $authUserGrantValueRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthCacheService $authCacheService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $io = new SymfonyStyle($input, $output);
        $io->block('Rejestracja modułów na podstawie konfiguracji');

        $existingModules = $this->moduleRepository->findAll();

        $rawModules = $this->configurationLoader->load();
        $io->progressStart(count($rawModules));

        foreach ($rawModules as $raw) {
            $namespace = $raw['namespace'];
            $dbModule = $this->moduleRepository->findOneByNamespace($namespace);
            $existingGrants = $this->grantRepository->findBy(['module' => $dbModule]);
            if (null === $dbModule) {
                $dbModule = new Module();
                $dbModule->setNamespace($namespace);
                $this->moduleRepository->add($dbModule, false);
            }

            $dbModule->setDescription($raw['description'] ?? '');
            $dbModule->setActive($raw['active'] ?? false);

            foreach ($raw['grants'] ?? [] as $grantData) {
                /** @var AuthGrant|null $dbGrant */
                $dbGrant = $this->grantRepository->findOneBySlug($grantData['slug']);
                if (null === $dbGrant) {
                    $dbGrant = new AuthGrant($grantData['slug'], $dbModule);
                    $this->grantRepository->add($dbGrant, false);
                }

                $dbGrant->setName($grantData['name'] ?? '');
                $dbGrant->setDescription($grantData['description'] ?? '');
                $dbGrant->setType(GrantType::from($grantData['type'] ?? 'boolean'));
                $options = $grantData['options'] ?? [];
                $grantOptions = new GrantOptionsCollection(...array_map(
                    fn($opt) => new GrantOption($opt['label'], $opt['optionSlug']),
                    $options
                ));
                $dbGrant->setOptions($grantOptions);
                $existingGrants = array_filter(
                    $existingGrants,
                    fn(AuthGrant $g) => $g->getSlug() !== $grantData['slug']
                );
            }
            // Remove grants that are no longer present in configuration
            foreach ($existingGrants as $obsoleteGrant) {
                foreach ($this->authUserGrantValueRepository->findBy(['grant' => $obsoleteGrant]) as $grantValue) {
                    $this->authUserGrantValueRepository->remove($grantValue);
                }
                foreach ($this->authRoleGrantValueRepository->findBy(['grant' => $obsoleteGrant]) as $grantValue) {
                    $this->authRoleGrantValueRepository->remove($grantValue);
                }
                $this->grantRepository->remove($obsoleteGrant, false);
            }
            $this->entityManager->flush();
            $io->progressAdvance();

            $existingModules = array_filter($existingModules, fn(Module $m) => $m->getNamespace() !== $namespace);
        }

        // Remove modules that are no longer present in configuration
        foreach ($existingModules as $obsoleteModule) {
            $this->moduleRepository->remove($obsoleteModule, false);
        }

        $this->entityManager->flush();
        // var/cache survives deploys and grants are cached for an hour; a grant handed out by a
        // migration that runs just before this command would otherwise stay invisible
        $this->authCacheService->invalidateAll();
        $io->progressFinish();

        $io->success('Zakończono rejestrację modułów');
        return self::SUCCESS;
    }
}
