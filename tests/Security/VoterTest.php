<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Diplome;
use App\Entity\Equivalence;
use App\Entity\User;
use App\Enum\UserRole;
use App\Security\Voter\DiplomeVoter;
use App\Security\Voter\EquivalenceVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class VoterTest extends TestCase
{
    public function testSuperAdminHasAccessViaRoleHierarchyInVoters(): void
    {
        $superAdmin = $this->createUserWithId(1, ['ROLE_SUPER_ADMIN']);
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($superAdmin);

        $security = $this->createStub(Security::class);
        $security->method('isGranted')
            ->willReturnCallback(static fn(string $role): bool => $role === 'ROLE_ADMIN');

        $equivalenceVoter = new EquivalenceVoter($security);
        $diplomeVoter = new DiplomeVoter($security);

        $equivalence = new Equivalence();
        $diplome = (new Diplome())->setTitre('Doctorat');

        self::assertSame(VoterInterface::ACCESS_GRANTED, $equivalenceVoter->vote($token, $equivalence, [EquivalenceVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $diplomeVoter->vote($token, $diplome, [DiplomeVoter::APPROVE]));
    }

    public function testCandidatePermissionsOnOwnAndOtherEquivalences(): void
    {
        $candidate = $this->createUserWithId(10, ['ROLE_CANDIDAT']);
        $otherUser = $this->createUserWithId(20, ['ROLE_CANDIDAT']);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($candidate);

        $security = $this->createStub(Security::class);
        $security->method('isGranted')
            ->willReturnCallback(static fn(string $role): bool => $role === 'ROLE_CANDIDAT');

        $voter = new EquivalenceVoter($security);

        $ownDossier = (new Equivalence())->setUser($candidate)->setStatus('draft');
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $ownDossier, [EquivalenceVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $ownDossier, [EquivalenceVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $ownDossier, [EquivalenceVoter::DELETE]));

        // Once submitted, candidate can VIEW but is locked from EDIT and DELETE
        $ownDossier->setStatus('submitted');
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $ownDossier, [EquivalenceVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $ownDossier, [EquivalenceVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $ownDossier, [EquivalenceVoter::DELETE]));

        // Once in_review, candidate can VIEW but cannot EDIT or DELETE
        $ownDossier->setStatus('in_review');
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $ownDossier, [EquivalenceVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $ownDossier, [EquivalenceVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $ownDossier, [EquivalenceVoter::DELETE]));

        // Cannot access another user's dossier
        $otherDossier = (new Equivalence())->setUser($otherUser)->setStatus('draft');
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $otherDossier, [EquivalenceVoter::VIEW]));
    }

    public function testAgentCanInspectAndInstructSubmittedDossierButCannotEditDraftOrDelete(): void
    {
        $agent = $this->createUserWithId(30, [UserRole::Agent->value]);
        $candidate = $this->createUserWithId(10, [UserRole::Candidat->value]);

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($agent);

        $security = $this->createStub(Security::class);
        $security->method('isGranted')
            ->willReturnCallback(static fn(string $role): bool => in_array($role, [UserRole::Agent->value, UserRole::Candidat->value], true));

        $voter = new EquivalenceVoter($security);

        $draftDossier = (new Equivalence())->setUser($candidate)->setStatus('draft');
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $draftDossier, [EquivalenceVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $draftDossier, [EquivalenceVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $draftDossier, [EquivalenceVoter::DELETE]));

        $submittedDossier = (new Equivalence())->setUser($candidate)->setStatus('submitted');
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $submittedDossier, [EquivalenceVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, $submittedDossier, [EquivalenceVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $submittedDossier, [EquivalenceVoter::DELETE]));
    }

    public function testAssignableRolesRestrictAdminEscalationToSuperAdmin(): void
    {
        $standardAdminChoices = UserRole::assignableChoices(false);
        self::assertNotContains(UserRole::Admin->value, $standardAdminChoices);
        self::assertNotContains(UserRole::SuperAdmin->value, $standardAdminChoices);
        self::assertContains(UserRole::Commission->value, $standardAdminChoices);

        $superAdminChoices = UserRole::assignableChoices(true);
        self::assertContains(UserRole::Admin->value, $superAdminChoices);
        self::assertContains(UserRole::SuperAdmin->value, $superAdminChoices);
    }

    /**
     * @param string[] $roles
     */
    private function createUserWithId(int $id, array $roles): User
    {
        $user = new User();
        $user->setEmail("user{$id}@example.com");
        $user->setRoles($roles);

        $ref = new \ReflectionProperty(User::class, 'id');
        $ref->setValue($user, $id);

        return $user;
    }
}
