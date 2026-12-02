<?php

namespace App\Tests\Functional;

use App\Entity\Account;
use App\Entity\MemberProfile;
use App\Entity\SubscriptionPlan;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class LoginRedirectTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private KernelBrowser $client;
    private string $plainPassword = 'Local-Test-Password-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        while ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testMemberLoginRedirectsToMemberDashboard(): void
    {
        $token = bin2hex(random_bytes(6));
        $plan = new SubscriptionPlan('LOGIN'.$token, 'Login plan', 2, 14);
        $account = new Account('login-member-'.$token.'@example.test');
        $account->setPasswordHash(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($account, $this->plainPassword));
        $member = new MemberProfile($account, $plan, 'LOGIN-'.$token);
        foreach ([$plan, $account, $member] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $this->login($account->getEmail());

        self::assertResponseRedirects('/mon-espace');
    }

    public function testStaffLoginRedirectsToAdmin(): void
    {
        $token = bin2hex(random_bytes(6));
        $account = new Account('login-staff-'.$token.'@example.test');
        $account->setPasswordHash(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($account, $this->plainPassword));
        $account->setRoles(['ROLE_LIBRARIAN']);
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        $this->login($account->getEmail());

        self::assertResponseRedirects('/admin');
    }

    public function testAdminLoginRedirectsToAdmin(): void
    {
        $token = bin2hex(random_bytes(6));
        $account = new Account('login-admin-'.$token.'@example.test');
        $account->setPasswordHash(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($account, $this->plainPassword));
        $account->setRoles(['ROLE_ADMIN']);
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        $this->login($account->getEmail());

        self::assertResponseRedirects('/admin');
    }

    private function login(string $email): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form();
        $form['_username'] = $email;
        $form['_password'] = $this->plainPassword;
        $this->client->submit($form);
    }
}
