<?php

namespace App\Form;

use App\Entity\Clown;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ClownFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $clown = $builder->getData();
        $submitLabel = $clown->getId() ? 'Person aktualisieren' : 'Person anlegen';
        $builder
            ->add('name', TextType::class)
            ->add('email', EmailType::class)
            ->add('phone', TextType::class, [
                'required' => false,
            ])
            ->add('gender', ChoiceType::class, [
                'choices' => [
                    'weiblich' => 'female',
                    'divers' => 'diverse',
                    'männlich' => 'male',
                ],
                'label' => 'Gender',
                'expanded' => true,
                'multiple' => false,
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'aktiv?',
                'required' => false,
            ])
            ->add('isAdmin', CheckboxType::class, [
                'label' => 'Büro?',
                'required' => false,
            ]);
        if (!$clown->getId()) {
            $builder->add('send_invitation_email', CheckboxType::class, [
                'label' => 'Einladungsmail senden?',
                'required' => false,
                'mapped' => false,
            ]);
        }
        $builder
            ->add('save', SubmitType::class, ['label' => $submitLabel])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Clown::class,
        ]);
    }
}
