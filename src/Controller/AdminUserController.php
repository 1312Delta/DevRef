<?php

namespace App\Controller;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/users')]
class AdminUserController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository
    ) {}

    #[Route('', name: 'app_admin_users')]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $users = $this->userRepository->findBy([], ['id' => 'ASC']);

        return $this->render('admin/users/index.html.twig', [
            'users' => $users,
        ]);
    }

    #[Route('/{id}/toggle-role/{role}', name: 'app_admin_user_toggle_role', methods: ['POST'])]
    public function toggleRole(int $id, string $role): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $user = $this->userRepository->find($id);
        if (!$user) {
            $this->addFlash('error', 'User not found');
            return $this->redirectToRoute('app_admin_users');
        }

        // Prevent removing own admin role
        if ($user->getId() === $this->getUser()->getId() && $role === 'ROLE_ADMIN') {
            $this->addFlash('error', 'You cannot remove your own admin role');
            return $this->redirectToRoute('app_admin_users');
        }

        $roles = $user->getRoles();
        $roleKey = array_search($role, $roles);

        if ($roleKey !== false) {
            // Remove role
            unset($roles[$roleKey]);
            $roles = array_values($roles); // Re-index array
            $user->setRoles($roles);
            $this->addFlash('success', "Role {$role} removed from {$user->getUsername()}");
        } else {
            // Add role
            $roles[] = $role;
            $user->setRoles(array_unique($roles));
            $this->addFlash('success', "Role {$role} added to {$user->getUsername()}");
        }

        $this->entityManager->flush();

        return $this->redirectToRoute('app_admin_users');
    }

    #[Route('/{id}/delete', name: 'app_admin_user_delete', methods: ['POST'])]
    public function deleteUser(int $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $user = $this->userRepository->find($id);
        if (!$user) {
            $this->addFlash('error', 'User not found');
            return $this->redirectToRoute('app_admin_users');
        }

        // Prevent deleting yourself
        if ($user->getId() === $this->getUser()->getId()) {
            $this->addFlash('error', 'You cannot delete your own account');
            return $this->redirectToRoute('app_admin_users');
        }

        $username = $user->getUsername();
        $this->entityManager->remove($user);
        $this->entityManager->flush();

        $this->addFlash('success', "User {$username} deleted successfully");
        return $this->redirectToRoute('app_admin_users');
    }
}
