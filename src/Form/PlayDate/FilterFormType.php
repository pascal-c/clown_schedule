<?php

namespace App\Form\PlayDate;

use App\Entity\Clown;
use App\Entity\PlayDate;
use App\Entity\Venue;
use App\Repository\ClownRepository;
use App\Repository\VenueRepository;
use App\Value\PlayDateFilter;
use App\Value\PlayDateType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

class FilterFormType extends AbstractType
{
    public function __construct(
        private TranslatorInterface $translator,
        private VenueRepository $venueRepository,
        private ClownRepository $clownRepository,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $venues = $this->venueRepository->all();
        $clowns = $this->clownRepository->all();

        $builder
            ->add('playDateType', EnumType::class, [
                'class' => PlayDateType::class,
                'attr' => ['class' => 'form-select form-select-sm'],
                'label' => 'Termintyp',
                'placeholder' => '--- Termintyp ---',
                'required' => false,
            ])
            ->add('playDateStatus', ChoiceType::class, [
                'choices' => array_combine(
                    array_map(fn (string $status) => $this->translator->trans($status), PlayDate::STATUSES),
                    PlayDate::STATUSES,
                ),
                'attr' => ['class' => 'form-select form-select-sm'],
                'placeholder' => '--- Status ---',
                'required' => false,
            ])
            ->add('venue', EntityType::class, [
                'class' => Venue::class,
                'choices' => $venues,
                'choice_label' => 'name',
                'attr' => ['class' => 'form-select form-select-sm'],
                'placeholder' => '--- Spielort ---',
                'required' => false,
            ])
            ->add('clown', EntityType::class, [
                'class' => Clown::class,
                'choices' => $clowns,
                'choice_label' => 'name',
                'attr' => ['class' => 'form-select form-select-sm'],
                'placeholder' => '--- Clown ---',
                'required' => false,
            ])
            ->add('apply', SubmitType::class, [
                'label' => 'anwenden',
                'attr' => ['class' => 'btn-primary btn btn-sm'],
            ])
            ->setMethod('GET')
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PlayDateFilter::class,
        ]);
    }
}
