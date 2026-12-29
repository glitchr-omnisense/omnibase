<?php

// Every omnipack/* plugin, on the bundles a base application runs on.
return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
    Symfony\Bundle\TwigBundle\TwigBundle::class => ['all' => true],
    Twig\Extra\TwigExtraBundle\TwigExtraBundle::class => ['all' => true],
    Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class => ['all' => true],
    Symfony\Bundle\MonologBundle\MonologBundle::class => ['all' => true],
    Symfony\Bundle\SecurityBundle\SecurityBundle::class => ['all' => true],
    Scheb\TwoFactorBundle\SchebTwoFactorBundle::class => ['all' => true],
    League\FlysystemBundle\FlysystemBundle::class => ['all' => true],
    Well\Known\WellKnownBundle::class => ['all' => true],
    Nelmio\SecurityBundle\NelmioSecurityBundle::class => ['all' => true],
    Nelmio\CorsBundle\NelmioCorsBundle::class => ['all' => true],
    HWI\Bundle\OAuthBundle\HWIOAuthBundle::class => ['all' => true],
    // The passkeys, with nothing configured: omnibridge/symfony gives its repositories and serves its pages.
    Webauthn\Bundle\WebauthnBundle::class => ['all' => true],
    Symfony\WebpackEncoreBundle\WebpackEncoreBundle::class => ['all' => true],
    Google\GoogleBundle::class => ['all' => true],
    ApiPlatform\Symfony\Bundle\ApiPlatformBundle::class => ['all' => true],
    Symfony\UX\TwigComponent\TwigComponentBundle::class => ['all' => true],
    // The guard of the forms: captchas, address lists, content classifiers (omnisense/omnishield).
    Omnishield\Bridge\Symfony\OmnishieldBundle::class => ['all' => true],
    // Documents signed for any entity: Base\Service\Signatures through omnisense/omnisign.
    Omnisign\Bridge\Symfony\OmnisignBundle::class => ['all' => true],
    // omnibase's bundle, omnibridge/symfony's since 5.0 (Base\BaseBundle until then).
    Base\BaseBundle::class => ['all' => true],
    // The back office; the shop and the forge sell and deliver through it.
    Base\Admin\AdminBundle::class => ['all' => true],
    Base\Marketplace\MarketplaceBundle::class => ['all' => true],
    // Public registers the shop's checkout asks (VAT numbers, French companies).
    Omnistate\Bridge\Symfony\OmnistateBundle::class => ['all' => true],
    // The repository viewer the forge's project dashboard opens.
    Git\GitBundle::class => ['all' => true],
    Base\Forge\ForgeBundle::class => ['all' => true],
    Base\Forum\ForumBundle::class => ['all' => true],
    Base\Mailbox\MailboxBundle::class => ['all' => true],
    // What the shop pays and ships through: the sibling families' bundles.
    Omnitrade\Bridge\Symfony\OmnitradeBundle::class => ['all' => true],
    Omnibus\Bridge\Symfony\OmnibusBundle::class => ['all' => true],
    // The back office's contextual help.
    Base\Wikidoc\WikidocBundle::class => ['all' => true],
]
// Not installed by the image: the blog, the classroom, the agenda, the scholar, the press and the consulting, for their own suites (`demo test blog`, `test classroom`, `test agenda`, `test scholar`, `test press`, `test consulting`,
// their checkouts mounted by compose.checkouts.yml). Their tests' bootstrap registers their classes; it is read
// here too, so that the commands run before the suite (the schema) see the same bundles as the tests.
+ (static function (): array {
    $bundles = ['blog' => 'Base\Blog\BlogBundle', 'classroom' => 'Base\Classroom\ClassroomBundle', 'agenda' => 'Base\Agenda\AgendaBundle', 'scholar' => 'Base\Scholar\ScholarBundle', 'press' => 'Base\Press\PressBundle', 'consulting' => 'Base\Consulting\ConsultingBundle'];
    $suite = (string) getenv('HARNESS_SUITE_BOOTSTRAP');
    foreach ($bundles as $plugin => $bundle) {
        if (str_contains($suite, '/omnipack/'.$plugin.'/') && is_file(dirname(__DIR__).'/'.$suite)) {
            require_once dirname(__DIR__).'/'.$suite;
        }
    }

    return array_fill_keys(array_filter($bundles, 'class_exists'), ['all' => true]);
})();
