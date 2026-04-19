<?php

namespace App\Controller;

use App\Entity\Language;
use App\Entity\Section;
use App\Entity\Tag;
use App\Repository\LanguageRepository;
use App\Repository\SectionRepository;
use App\Repository\TagRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/admin/manage')]
class AdminManagementController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LanguageRepository $languageRepository,
        private SectionRepository $sectionRepository,
        private TagRepository $tagRepository,
        private SluggerInterface $slugger,
    ) {}

    // ---------- LANGUAGES ----------

    #[Route('/languages', name: 'app_admin_manage_languages', methods: ['GET'])]
    public function languages(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/manage/languages.html.twig', [
            'languages' => $this->languageRepository->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/languages/save', name: 'app_admin_manage_language_save', methods: ['POST'])]
    public function saveLanguage(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $id = $request->request->get('id');
        $language = $id ? $this->languageRepository->find($id) : new Language();
        if ($id && !$language) {
            $this->addFlash('error', 'Language not found');
            return $this->redirectToRoute('app_admin_manage_languages');
        }

        $name = trim((string) $request->request->get('name', ''));
        $slug = trim((string) $request->request->get('slug', ''));
        $description = $request->request->get('description') ?: null;
        $isActive = $request->request->getBoolean('is_active');

        if ($name === '') {
            $this->addFlash('error', 'Name is required');
            return $this->redirectToRoute('app_admin_manage_languages');
        }

        if ($slug === '') {
            $slug = strtolower((string) $this->slugger->slug($name));
        }

        $language->setName($name);
        $language->setSlug($slug);
        $language->setDescription($description);
        $language->setIsActive($isActive);

        if (!$language->getId()) {
            $this->entityManager->persist($language);
        }
        $this->entityManager->flush();

        $this->addFlash('success', 'Language saved');
        return $this->redirectToRoute('app_admin_manage_languages');
    }

    #[Route('/languages/{id}/delete', name: 'app_admin_manage_language_delete', methods: ['POST'])]
    public function deleteLanguage(int $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $language = $this->languageRepository->find($id);
        if (!$language) {
            $this->addFlash('error', 'Language not found');
            return $this->redirectToRoute('app_admin_manage_languages');
        }

        $this->entityManager->remove($language);
        $this->entityManager->flush();

        $this->addFlash('success', 'Language deleted (cascaded to its sections and content)');
        return $this->redirectToRoute('app_admin_manage_languages');
    }

    // ---------- SECTIONS ----------

    #[Route('/sections', name: 'app_admin_manage_sections', methods: ['GET'])]
    public function sections(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/manage/sections.html.twig', [
            'sections'  => $this->sectionRepository->findBy([], ['sortOrder' => 'ASC']),
            'languages' => $this->languageRepository->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/sections/save', name: 'app_admin_manage_section_save', methods: ['POST'])]
    public function saveSection(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $id = $request->request->get('id');
        $section = $id ? $this->sectionRepository->find($id) : new Section();
        if ($id && !$section) {
            $this->addFlash('error', 'Section not found');
            return $this->redirectToRoute('app_admin_manage_sections');
        }

        $name = trim((string) $request->request->get('name', ''));
        $slug = trim((string) $request->request->get('slug', ''));
        $sortOrder = (int) $request->request->get('sortOrder', 0);
        $languageId = $request->request->get('language');

        if ($name === '' || !$languageId) {
            $this->addFlash('error', 'Name and language are required');
            return $this->redirectToRoute('app_admin_manage_sections');
        }

        $language = $this->languageRepository->find($languageId);
        if (!$language) {
            $this->addFlash('error', 'Language not found');
            return $this->redirectToRoute('app_admin_manage_sections');
        }

        if ($slug === '') {
            $slug = strtolower((string) $this->slugger->slug($name));
        }

        $section->setName($name);
        $section->setSlug($slug);
        $section->setSortOrder($sortOrder);
        $section->setLanguage($language);

        if (!$section->getId()) {
            $this->entityManager->persist($section);
        }
        $this->entityManager->flush();

        $this->addFlash('success', 'Section saved');
        return $this->redirectToRoute('app_admin_manage_sections');
    }

    #[Route('/sections/{id}/delete', name: 'app_admin_manage_section_delete', methods: ['POST'])]
    public function deleteSection(int $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $section = $this->sectionRepository->find($id);
        if (!$section) {
            $this->addFlash('error', 'Section not found');
            return $this->redirectToRoute('app_admin_manage_sections');
        }

        $this->entityManager->remove($section);
        $this->entityManager->flush();

        $this->addFlash('success', 'Section deleted (cascaded to its content)');
        return $this->redirectToRoute('app_admin_manage_sections');
    }

    // ---------- TAGS ----------

    #[Route('/tags', name: 'app_admin_manage_tags', methods: ['GET'])]
    public function tags(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('admin/manage/tags.html.twig', [
            'tags' => $this->tagRepository->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/tags/save', name: 'app_admin_manage_tag_save', methods: ['POST'])]
    public function saveTag(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $id = $request->request->get('id');
        $tag = $id ? $this->tagRepository->find($id) : new Tag();
        if ($id && !$tag) {
            $this->addFlash('error', 'Tag not found');
            return $this->redirectToRoute('app_admin_manage_tags');
        }

        $name = trim((string) $request->request->get('name', ''));
        $slug = trim((string) $request->request->get('slug', ''));

        if ($name === '') {
            $this->addFlash('error', 'Name is required');
            return $this->redirectToRoute('app_admin_manage_tags');
        }

        if ($slug === '') {
            $slug = strtolower((string) $this->slugger->slug($name));
        }

        $tag->setName($name);
        $tag->setSlug($slug);

        if (!$tag->getId()) {
            $this->entityManager->persist($tag);
        }
        $this->entityManager->flush();

        $this->addFlash('success', 'Tag saved');
        return $this->redirectToRoute('app_admin_manage_tags');
    }

    #[Route('/tags/{id}/delete', name: 'app_admin_manage_tag_delete', methods: ['POST'])]
    public function deleteTag(int $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $tag = $this->tagRepository->find($id);
        if (!$tag) {
            $this->addFlash('error', 'Tag not found');
            return $this->redirectToRoute('app_admin_manage_tags');
        }

        $this->entityManager->remove($tag);
        $this->entityManager->flush();

        $this->addFlash('success', 'Tag deleted');
        return $this->redirectToRoute('app_admin_manage_tags');
    }
}
