<?php

namespace App\Form;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class ProfileFormType extends AbstractType
{
    public function __construct(
        private UserRepository $userRepository
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $userRepository = $this->userRepository;
        $originalEmail = $options['original_email'] ?? '';

        $builder
            ->add('username', TextType::class, [
                'label' => 'Username',
                'constraints' => [
                    new NotBlank(
                        message: 'Please enter a username',
                    ),
                    new Length(
                        min: 3,
                        minMessage: 'Username must be at least {{ limit }} characters',
                        max: 100,
                    ),
                ],
                'attr' => [
                    'class' => 'w-full px-4 py-2 border border-indigo-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500',
                    'placeholder' => 'Your username',
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email address',
                'mapped' => false,
                'data' => $originalEmail,
                'constraints' => [
                    new NotBlank(
                        message: 'Please enter your email address',
                    ),
                    new Email(
                        message: 'Please enter a valid email address',
                    ),
                    new Callback(function ($email, ExecutionContextInterface $context) use ($userRepository, $originalEmail) {
                        if (!$email || $email === $originalEmail) {
                            return;
                        }

                        // Check if email is already in use
                        $existingUser = $userRepository->findOneBy(['email' => $email]);
                        if ($existingUser) {
                            $context->buildViolation('This email address is already in use by another account.')
                                ->addViolation();
                            return;
                        }

                        // Check if email is pending for another user
                        $form = $context->getRoot();
                        $user = $form->getData();
                        $pendingUser = $userRepository->findOneBy(['pendingEmail' => $email]);
                        if ($pendingUser && $user && $pendingUser->getId() !== $user->getId()) {
                            $context->buildViolation('This email address is already pending verification for another account.')
                                ->addViolation();
                        }
                    }),
                ],
                'attr' => [
                    'class' => 'w-full px-4 py-2 border border-indigo-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500',
                    'placeholder' => 'you@email.com',
                ],
            ])
            ->add('profilePictureFile', FileType::class, [
                'label' => 'Profile picture',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File(
                        maxSize: '2M',
                        mimeTypes: [
                            'image/jpeg',
                            'image/png',
                            'image/gif',
                            'image/webp',
                        ],
                        mimeTypesMessage: 'Please upload a valid image (JPG, PNG, GIF, WEBP)',
                    )
                ],
                'attr' => [
                    'class' => 'w-full px-4 py-2 border border-indigo-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500',
                    'accept' => 'image/*',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'original_email' => null,
        ]);
    }
}
