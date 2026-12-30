<?php

namespace App\Component;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent('people_navigation', template: 'components/sub_navigation.html.twig')]
class PeopleNavigationComponent
{
    public string $active;
    public array $navigationItems;

    public function __construct(
        private UrlGeneratorInterface $urlHelper,
        private TranslatorInterface $translator,
    ) {
    }

    public function mount(string $active = 'people'): void
    {
        $this->active = $active;
        $this->navigationItems = [
            'people' => [
                'label' => $this->translator->trans('Personen'),
                'url' => $this->urlHelper->generate('clown_index'),
            ],
            'groups' => [
                'label' => $this->translator->trans('Gruppen'),
                'url' => $this->urlHelper->generate('group_index'),
            ],
        ];
    }
}
