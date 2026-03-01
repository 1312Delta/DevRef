<?php

namespace App\Controller;

use App\Entity\Content;
use App\Entity\ContentContribution;
use App\Entity\Language;
use App\Entity\LanguageContribution;
use App\Entity\Section;
use App\Entity\SectionContribution;
use App\Enum\ContributionStatus;
use App\Repository\ContentContributionRepository;
use App\Repository\LanguageContributionRepository;
use App\Repository\LanguageRepository;
use App\Repository\SectionContributionRepository;
use App\Repository\SectionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/contribute')]
class ContributeController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LanguageRepository $languageRepository,
        private SectionRepository $sectionRepository,
        private LanguageContributionRepository $languageContributionRepository,
        private SectionContributionRepository $sectionContributionRepository,
        private ContentContributionRepository $contentContributionRepository
    ) {}

    #[Route('', name: 'app_contribute')]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();

        // Get user's pending contributions
        $pendingLanguages = $this->languageContributionRepository->findBy(
            ['submittedBy' => $user, 'status' => ContributionStatus::Pending],
            ['submittedAt' => 'DESC']
        );

        $pendingSections = $this->sectionContributionRepository->findBy(
            ['submittedBy' => $user, 'status' => ContributionStatus::Pending],
            ['submittedAt' => 'DESC']
        );

        $pendingContent = $this->contentContributionRepository->findBy(
            ['submittedBy' => $user, 'status' => ContributionStatus::Pending],
            ['submittedAt' => 'DESC']
        );

        return $this->render('contribute/index.html.twig', [
            'pendingLanguages' => $pendingLanguages,
            'pendingSections' => $pendingSections,
            'pendingContent' => $pendingContent,
        ]);
    }

    #[Route('/language', name: 'app_contribute_language')]
    public function contributeLanguage(Request $request): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        if ($request->isMethod('POST')) {
            $user = $this->getUser();

            $contribution = new LanguageContribution();
            $contribution->setName($request->request->get('name'));
            $contribution->setSlug($request->request->get('slug'));
            $contribution->setDescription($request->request->get('description'));
            $contribution->setSubmittedBy($user);
            $contribution->setSubmittedAt(new \DateTimeImmutable());

            // Auto-approve if user has ROLE_CONTRIBUTOR, otherwise pending
            if ($this->isGranted('ROLE_CONTRIBUTOR')) {
                $contribution->setStatus(ContributionStatus::Approved);
                $contribution->setReviewedBy($user);
                $contribution->setReviewedAt(new \DateTimeImmutable());

                // Create actual Language entity
                $language = new Language();
                $language->setName($contribution->getName());
                $language->setSlug($contribution->getSlug());
                $language->setDescription($contribution->getDescription());
                $language->setIsActive(true);

                $this->entityManager->persist($language);
                $contribution->setApprovedLanguage($language);

                $this->addFlash('success', 'Language created successfully!');
            } else {
                $contribution->setStatus(ContributionStatus::Pending);
                $this->addFlash('success', 'Language contribution submitted for review!');
            }

            $this->entityManager->persist($contribution);
            $this->entityManager->flush();

            return $this->redirectToRoute('app_contribute');
        }

        return $this->render('contribute/language.html.twig');
    }

    #[Route('/section', name: 'app_contribute_section')]
    public function contributeSection(Request $request): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $languages = $this->languageRepository->findBy(['is_active' => true], ['name' => 'ASC']);

        if ($request->isMethod('POST')) {
            $user = $this->getUser();
            $language = $this->languageRepository->find($request->request->get('language_id'));

            if (!$language) {
                $this->addFlash('error', 'Invalid language selected');
                return $this->redirectToRoute('app_contribute_section');
            }

            $contribution = new SectionContribution();
            $contribution->setName($request->request->get('name'));
            $contribution->setSlug($request->request->get('slug'));
            $contribution->setLanguage($language);
            $contribution->setSortOrder((int) $request->request->get('sort_order', 0));
            $contribution->setSubmittedBy($user);
            $contribution->setSubmittedAt(new \DateTimeImmutable());

            // Auto-approve if user has ROLE_CONTRIBUTOR, otherwise pending
            if ($this->isGranted('ROLE_CONTRIBUTOR')) {
                $contribution->setStatus(ContributionStatus::Approved);
                $contribution->setReviewedBy($user);
                $contribution->setReviewedAt(new \DateTimeImmutable());

                // Create actual Section entity
                $section = new Section();
                $section->setName($contribution->getName());
                $section->setSlug($contribution->getSlug());
                $section->setLanguage($contribution->getLanguage());
                $section->setSortOrder($contribution->getSortOrder());

                $this->entityManager->persist($section);
                $contribution->setApprovedSection($section);

                $this->addFlash('success', 'Section created successfully!');
            } else {
                $contribution->setStatus(ContributionStatus::Pending);
                $this->addFlash('success', 'Section contribution submitted for review!');
            }

            $this->entityManager->persist($contribution);
            $this->entityManager->flush();

            return $this->redirectToRoute('app_contribute');
        }

        return $this->render('contribute/section.html.twig', [
            'languages' => $languages,
        ]);
    }

    #[Route('/content/sections/{languageId}', name: 'app_contribute_content_sections', methods: ['GET'])]
    public function getSections(int $languageId): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $language = $this->languageRepository->find($languageId);
        if (!$language) {
            return $this->json(['sections' => []]);
        }

        $sections = $this->sectionRepository->findBy(
            ['language' => $language],
            ['sortOrder' => 'ASC']
        );

        $sectionsData = array_map(fn($section) => [
            'id' => $section->getId(),
            'name' => $section->getName(),
        ], $sections);

        return $this->json(['sections' => $sectionsData]);
    }

    #[Route('/content', name: 'app_contribute_content')]
    public function contributeContent(Request $request): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $languages = $this->languageRepository->findBy(['is_active' => true], ['name' => 'ASC']);
        $sections = [];

        $selectedLanguageId = $request->query->get('language');
        if ($selectedLanguageId) {
            $sections = $this->sectionRepository->findBy(
                ['language' => $selectedLanguageId],
                ['sortOrder' => 'ASC']
            );
        }

        if ($request->isMethod('POST')) {
            $user = $this->getUser();
            $section = $this->sectionRepository->find($request->request->get('section_id'));

            if (!$section) {
                $this->addFlash('error', 'Invalid section selected');
                return $this->redirectToRoute('app_contribute_content');
            }

            $contribution = new ContentContribution();
            $contribution->setTitle($request->request->get('title'));
            $contribution->setType(\App\Enum\ContentType::from($request->request->get('type')));
            $contribution->setCodeExample($request->request->get('code_example'));
            $contribution->setSection($section);
            $contribution->setSortOrder((int) $request->request->get('sort_order', 0));
            $contribution->setSubmittedBy($user);
            $contribution->setSubmittedAt(new \DateTimeImmutable());

            // Auto-approve if user has ROLE_CONTRIBUTOR, otherwise pending
            if ($this->isGranted('ROLE_CONTRIBUTOR')) {
                $contribution->setStatus(ContributionStatus::Approved);
                $contribution->setReviewedBy($user);
                $contribution->setReviewedAt(new \DateTimeImmutable());

                // Create actual Content entity
                $content = new Content();
                $content->setTitle($contribution->getTitle());
                $content->setType($contribution->getType());
                $content->setCodeExample($contribution->getCodeExample());
                $content->setSection($contribution->getSection());
                $content->setSortOrder($contribution->getSortOrder());

                $this->entityManager->persist($content);
                $contribution->setApprovedContent($content);

                $this->addFlash('success', 'Content created successfully!');
            } else {
                $contribution->setStatus(ContributionStatus::Pending);
                $this->addFlash('success', 'Content contribution submitted for review!');
            }

            $this->entityManager->persist($contribution);
            $this->entityManager->flush();

            return $this->redirectToRoute('app_contribute');
        }

        return $this->render('contribute/content.html.twig', [
            'languages' => $languages,
            'sections' => $sections,
        ]);
    }
}
