<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Créer un administrateur avec un mot de passe sécurisé'
)]
class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_OPTIONAL, 'Email de l’administrateur', 'admin@equivalence.mg')
            ->addOption('password', null, InputOption::VALUE_OPTIONAL, 'Mot de passe (généré aléatoirement si omis)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = strtolower(trim((string) $input->getOption('email')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $output->writeln('<error>Adresse email invalide.</error>');
            return Command::FAILURE;
        }

        $existingUser = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($existingUser !== null) {
            $output->writeln('<error>Utilisateur déjà existant.</error>');
            return Command::FAILURE;
        }

        $plainPassword = (string) ($input->getOption('password') ?? '');
        $generated = false;
        if ($plainPassword === '') {
            $plainPassword = bin2hex(random_bytes(12));
            $generated = true;
        }

        $user = new User();
        $user->setEmail($email);
        $user->setRoles(['ROLE_ADMIN']);
        $user->setIsVerified(true);
        $user->setVerifiedAt(new \DateTimeImmutable());
        $user->setPassword($this->hasher->hashPassword($user, $plainPassword));

        $this->em->persist($user);
        $this->em->flush();

        $output->writeln(sprintf('<info>Administrateur "%s" créé avec succès.</info>', $email));
        if ($generated) {
            $output->writeln(sprintf('<comment>Mot de passe généré : %s</comment>', $plainPassword));
        }

        return Command::SUCCESS;
    }
}
