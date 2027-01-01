<?php

namespace App\Form;

use App\Entity\Clown;
use App\Entity\Group;
use App\Repository\ClownRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ButtonType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class GroupFormType extends AbstractType
{
    public function __construct(private ClownRepository $clownRepository)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $group = $builder->getData();

        $disabled = 1 === $group?->id || 2 === $group?->id;
        $builder
            ->add('name', TextType::class)
            /*->add('description', TextareaType::class, [
                'required' => false,
                'disabled' => $disabled,
            ])*/
            ->add('users', EntityType::class, [
                'class' => Clown::class,
                'choices' => $this->clownRepository->all(),
                'choice_label' => 'name',
                'required' => true,
                'label' => 'Mitglieder',
                'multiple' => true,
                'expanded' => true,
                'disabled' => $disabled,
            ])
            ->add('cancel', ButtonType::class, [
                'label' => 'zurück',
                'attr' => ['onClick' => 'history.back()', 'class' => 'btn-secondary btn-link'],
            ])
            ->add('save', SubmitType::class, ['label' => 'speichern'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Group::class,
        ]);
    }
}
