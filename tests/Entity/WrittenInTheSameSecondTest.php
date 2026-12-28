<?php

namespace Tests\Base\Entity;

use App\Entity\User;
use Base\Entity\Thread;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Base\Database\Backend\BothBackends;

/**
 * What is not a column (a plain password, a scheduled thread's hour that has come) reaches the database through the
 * entity's `updatedAt`: the date changes, the entity is written, its behaviours run (#[Hashify], the thread's events).
 * A date is stored to the second, and Doctrine compares what is stored (ORM 3.8): given in the second the row was
 * already written in, it was no change, nothing was written and the password chosen was lost - after a sign-in, which
 * writes the member, two times out of three.
 */
final class WrittenInTheSameSecondTest extends KernelTestCase
{
    use BothBackends;

    /** @var list<array{0: class-string, 1: mixed}> */
    private array $created = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] ??= 'phpunit';
    }

    protected function tearDown(): void
    {
        $entityManager = $this->entityManager();
        $entityManager->clear();
        foreach ($this->created as [$class, $id]) {
            if ($entity = $entityManager->find($class, $id)) {
                $entityManager->remove($entity);
            }
        }
        $entityManager->flush();

        parent::tearDown();
    }

    /** @dataProvider backends */
    public function testAPasswordGivenInTheSecondTheMemberWasWrittenIsTheMembers(string $backend): void
    {
        $id = $this->member('the-first-password');
        $user = $this->writtenThisSecond($backend, $id);

        $user->setPlainPassword('the-chosen-password');
        $this->unitOfWork($backend)->flush();

        self::assertEmpty($user->getPlainPassword(), 'erased once it is written');
        $this->assertPassword($id, 'the-chosen-password', 'the-first-password');
    }

    /** A form fills the member in, its processor again: the last one given is kept. */
    public function testThePasswordGivenLastIsKept(): void
    {
        $id = $this->member('the-first-password');
        $user = $this->writtenThisSecond('doctrine', $id);

        foreach (['one-password', 'another-password', 'the-chosen-password'] as $password) {
            $user->setPlainPassword($password);
        }
        $this->entityManager()->flush();

        $this->assertPassword($id, 'the-chosen-password', 'the-first-password');
    }

    /** Then changed again and again, as fast as it can be. */
    public function testEachPasswordOfARowIsKept(): void
    {
        $id = $this->member('the-first-password');
        $before = 'the-first-password';
        foreach (['the-second-password', 'the-third-password', 'the-fourth-password'] as $password) {
            $user = $this->entityManager()->find(User::class, $id);
            $user->setPlainPassword($password);
            $this->entityManager()->flush();
            $this->entityManager()->clear();

            $this->assertPassword($id, $password, $before);
            $before = $password;
        }
    }

    /**
     * @testWith ["doctrine", null]
     *           ["doctrine", ""]
     *           ["eloquent", null]
     *           ["eloquent", ""]
     */
    public function testNothingIsWrittenWhenNoPasswordIsGiven(string $backend, ?string $none): void
    {
        $id = $this->member('the-first-password');
        $this->write(User::class, $id, '2020-01-01 00:00:00');

        $user = $this->find($backend, User::class, $id);
        $user->setPlainPassword($none);
        $this->unitOfWork($backend)->flush();

        self::assertSame('2020-01-01 00:00:00', $this->row($id)['updatedAt']);
        $this->assertPassword($id, 'the-first-password', '');
    }

    public function testAThreadPokedInTheSecondItWasWrittenIsWritten(): void
    {
        $thread = (new Thread())->setTitle('A scheduled thread');
        $this->entityManager()->persist($thread);
        $this->entityManager()->flush();
        $this->created[] = [Thread::class, $thread->getId()];
        $thread = $this->writtenThisSecond('doctrine', $thread->getId(), Thread::class);

        $thread->poke();
        $this->entityManager()->getUnitOfWork()->computeChangeSets();

        self::assertTrue($this->entityManager()->getUnitOfWork()->isScheduledForUpdate($thread));
    }

    /** An application's account may have a name of its own, which is asked for. */
    private function named(object $user, string $name): void
    {
        method_exists($user, 'setUsername') && $user->setUsername($name);
    }

    private function member(string $password): int
    {
        $user = new User();
        $name = 'second'.bin2hex(random_bytes(4));
        $this->named($user, $name);
        $user->setEmail($name.'@example.org');
        $user->setPlainPassword($password);
        $user->setRoles(['ROLE_USER']);
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();
        $this->created[] = [User::class, $user->getId()];

        // Written once more, as any account in use: the flush that follows a creation settles the order of its roles.
        $this->entityManager()->clear();
        $this->entityManager()->find(User::class, $user->getId());
        $this->entityManager()->flush();
        $this->entityManager()->clear();

        return $user->getId();
    }

    /**
     * The entity as a page reads it when its row was written in this very second (early in it: what follows is too).
     *
     * @param class-string $class
     */
    private function writtenThisSecond(string $backend, int $id, string $class = User::class): object
    {
        time_sleep_until(ceil(microtime(true)) + 0.01);
        $this->write($class, $id, gmdate('Y-m-d H:i:s'));

        return $this->find($backend, $class, $id) ?? throw new \LogicException(sprintf('No %s #%d.', $class, $id));
    }

    private function assertPassword(int $id, string $password, string $former): void
    {
        $row = $this->row($id);
        self::assertTrue(password_verify($password, $row['password']), 'the password given is the member\'s');
        self::assertFalse(password_verify($former, $row['password']), 'the former one is no longer');
        self::assertLessThanOrEqual(gmdate('Y-m-d H:i:s'), $row['updatedAt'], 'written at a date that has come');
    }

    /**
     * The row's date, as a request before this one wrote it.
     *
     * @param class-string $class
     */
    private function write(string $class, int $id, string $updatedAt): void
    {
        [$table, $columns] = $this->table($class);
        $this->entityManager()->getConnection()->update($table, [$columns['updatedAt'] => $updatedAt], ['id' => $id]);
        $this->entityManager()->clear();
    }

    /** @return array{password: string, updatedAt: string} the member's row */
    private function row(int $id): array
    {
        [$table, $columns] = $this->table(User::class);
        $row = $this->entityManager()->getConnection()->fetchAssociative('SELECT * FROM '.$table.' WHERE id = ?', [$id]) ?: [];

        return ['password' => (string) $row[$columns['password']], 'updatedAt' => (string) $row[$columns['updatedAt']]];
    }

    /**
     * The table that holds the date, the class's own or its parent's, and the names of its columns.
     *
     * @param class-string $class
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function table(string $class): array
    {
        $metadata = $this->entityManager()->getClassMetadata($class);
        $declaring = $this->entityManager()->getClassMetadata($metadata->getFieldMapping('updatedAt')->inherited ?? $class);

        return [$this->entityManager()->getConnection()->quoteSingleIdentifier($declaring->getTableName()), $declaring->fieldNames ? array_flip($declaring->fieldNames) : []];
    }
}
