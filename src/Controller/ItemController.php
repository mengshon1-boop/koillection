<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Datum;
use App\Entity\Item;
use App\Entity\Loan;
use App\Entity\Template;
use App\Form\Type\Entity\ItemType;
use App\Form\Type\Entity\LoanType;
use App\Form\Type\Model\ScrapingItemType;
use App\Model\ScrapingItem;
use App\Repository\ChoiceListRepository;
use App\Repository\CollectionRepository;
use App\Repository\ItemRepository;
use App\Repository\TagRepository;
use App\Service\ItemNameGuesser;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class ItemController extends AbstractController
{
    private array $originalItemState = [];
    private array $originalDataState = [];

    #[Route(path: '/items/add', name: 'app_item_add', methods: ['GET', 'POST'])]
    public function add(
        Request $request,
        CollectionRepository $collectionRepository,
        ChoiceListRepository $choiceListRepository,
        TagRepository $tagRepository,
        TranslatorInterface $translator,
        ItemNameGuesser $itemNameGuesser,
        ManagerRegistry $managerRegistry
    ): Response {
        $collection = null;
        if ($request->query->has('collection')) {
            $collection = $collectionRepository->find($request->query->get('collection'));
        }

        if ($collection === null) {
            throw $this->createNotFoundException();
        }

        $item = new Item();
        $item
            ->setCollection($collection)
            ->setVisibility($collection->getVisibility())
        ;

        $template = $collection->getItemsDefaultTemplate();
        if ($template instanceof Template) {
            foreach ($template->getFields() as $field) {
                $item->addData((new Datum())
                    ->setLabel($field->getName())
                    ->setType($field->getType())
                    ->setPosition($field->getPosition())
                    ->setChoiceList($field->getChoiceList())
                    ->setVisibility($field->getVisibility())
                );
            }
        }

        $suggestedNames = [];
        if ($request->isMethod('GET')) {
            $item->setTags(new ArrayCollection($tagRepository->findRelatedToCollection($collection)));
            $suggestedNames = $itemNameGuesser->guess($item);
        }

        $form = $this->createForm(ItemType::class, $item);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em = $managerRegistry->getManager();
            $connection = $em->getConnection();

            $connection->beginTransaction();
            try {
                $em->persist($item);
                $em->flush();
                $connection->commit();

                $this->addFlash('notice', $translator->trans('message.item_added', ['item' => $item->getName()]));

                if ($request->request->has('save_and_add_another')) {
                    return $this->redirectToRoute('app_item_add', ['collection' => $item->getCollection()->getId()]);
                }

                return $this->redirectToRoute('app_collection_show', ['id' => $item->getCollection()->getId()]);
            } catch (\Exception $e) {
                $connection->rollBack();
                throw $e;
            }
        }

        return $this->render('App/Item/add.html.twig', [
            'form' => $form,
            'scrapingForm' => $this->createForm(ScrapingItemType::class, new ScrapingItem()),
            'item' => $item,
            'collection' => $collection,
            'suggestedNames' => $suggestedNames,
            'choiceLists' => $choiceListRepository->findAll(),
        ]);
    }

    #[Route(path: '/items/{id}', name: 'app_item_show', methods: ['GET'])]
    #[Route(path: '/user/{username}/items/{id}', name: 'app_shared_item_show', methods: ['GET'])]
    public function show(
        #[MapEntity(expr: 'repository.findById(id)')] Item $item,
        ItemRepository $itemRepository
    ): Response {
        $nextAndPrevious = $itemRepository->findNextAndPrevious($item, $item->getCollection());

        return $this->render('App/Item/show.html.twig', [
            'item' => $item,
            'previousItem' => $nextAndPrevious['previous'],
            'nextItem' => $nextAndPrevious['next'],
        ]);
    }

    #[Route(path: '/items/{id}/edit', name: 'app_item_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        #[MapEntity(expr: 'repository.findById(id)')] Item $item,
        TranslatorInterface $translator,
        ManagerRegistry $managerRegistry,
        ChoiceListRepository $choiceListRepository
    ): Response {
        $this->saveOriginalState($item);

        $form = $this->createForm(ItemType::class, $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em = $managerRegistry->getManager();
            $connection = $em->getConnection();

            $connection->beginTransaction();
            try {
                $em->flush();
                $connection->commit();

                $this->clearOriginalState();
                $this->addFlash('notice', $translator->trans('message.item_edited', ['item' => $item->getName()]));

                return $this->redirectToRoute('app_item_show', ['id' => $item->getId()]);
            } catch (\Exception $e) {
                $connection->rollBack();
                $this->restoreOriginalState($item, $em);
                throw $e;
            }
        }

        return $this->render('App/Item/edit.html.twig', [
            'form' => $form,
            'scrapingForm' => $this->createForm(ScrapingItemType::class, new ScrapingItem(true)),
            'item' => $item,
            'collection' => $item->getCollection(),
            'choiceLists' => $choiceListRepository->findAll(),
        ]);
    }

    #[Route(path: '/items/{id}/delete', name: 'app_item_delete', methods: ['POST'])]
    public function delete(Request $request, Item $item, TranslatorInterface $translator, ManagerRegistry $managerRegistry): Response
    {
        $collection = $item->getCollection();

        $form = $this->createDeleteForm('app_item_delete', $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em = $managerRegistry->getManager();
            $connection = $em->getConnection();

            $connection->beginTransaction();
            try {
                $em->remove($item);
                $em->flush();
                $connection->commit();

                $this->addFlash('notice', $translator->trans('message.item_deleted', ['item' => $item->getName()]));
            } catch (\Exception $e) {
                $connection->rollBack();
                throw $e;
            }
        }

        return $this->redirectToRoute('app_collection_show', ['id' => $collection->getId()]);
    }

    #[Route(path: '/items/{id}/loan', name: 'app_item_loan', methods: ['GET', 'POST'])]
    public function loan(Request $request, Item $item, TranslatorInterface $translator, ManagerRegistry $managerRegistry): Response
    {
        $this->denyAccessUnlessFeaturesEnabled(['loans']);

        $loan = new Loan();
        $loan->setItem($item);

        $form = $this->createForm(LoanType::class, $loan);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em = $managerRegistry->getManager();
            $connection = $em->getConnection();

            $connection->beginTransaction();
            try {
                $em->persist($loan);
                $em->flush();
                $connection->commit();

                $this->addFlash('notice', $translator->trans('message.loan', ['item' => $item->getName()]));

                return $this->redirectToRoute('app_item_show', ['id' => $item->getId()]);
            } catch (\Exception $e) {
                $connection->rollBack();
                throw $e;
            }
        }

        return $this->render('App/Loan/loan.html.twig', [
            'item' => $item,
            'form' => $form,
        ]);
    }

    #[Route(path: '/items/autocomplete/{search}', name: 'app_item_autocomplete', methods: ['GET'])]
    public function autocomplete(string $search, ItemRepository $itemRepository, Packages $assetManager): JsonResponse
    {
        $items = $itemRepository->findLike($search);
        $data = [];
        foreach ($items as $item) {
            $data[] = [
                'id' => $item->getId(),
                'text' => $item->getName(),
                'image' => $item->getImageSmallThumbnail() ? $assetManager->getUrl($item->getImageSmallThumbnail()) : null,
            ];
        }

        return new JsonResponse($data);
    }

    private function saveOriginalState(Item $item): void
    {
        $this->originalItemState = [
            'name' => $item->getName(),
            'quantity' => $item->getQuantity(),
            'visibility' => $item->getVisibility(),
            'scrapedFromUrl' => $item->getScrapedFromUrl(),
            'collection' => $item->getCollection(),
            'image' => $item->getImage(),
            'imageSmallThumbnail' => $item->getImageSmallThumbnail(),
            'imageLargeThumbnail' => $item->getImageLargeThumbnail(),
        ];

        $this->originalDataState = [];
        foreach ($item->getData() as $datum) {
            $this->originalDataState[$datum->getId()] = [
                'type' => $datum->getType(),
                'label' => $datum->getLabel(),
                'value' => $datum->getValue(),
                'position' => $datum->getPosition(),
                'visibility' => $datum->getVisibility(),
                'currency' => $datum->getCurrency(),
                'choiceList' => $datum->getChoiceList(),
                'image' => $datum->getImage(),
                'imageSmallThumbnail' => $datum->getImageSmallThumbnail(),
                'imageLargeThumbnail' => $datum->getImageLargeThumbnail(),
                'file' => $datum->getFile(),
                'originalFilename' => $datum->getOriginalFilename(),
                'video' => $datum->getVideo(),
            ];
        }
    }

    private function restoreOriginalState(Item $item, EntityManagerInterface $em): void
    {
        if (empty($this->originalItemState)) {
            return;
        }

        $item->setName($this->originalItemState['name']);
        $item->setQuantity($this->originalItemState['quantity']);
        $item->setVisibility($this->originalItemState['visibility']);
        $item->setScrapedFromUrl($this->originalItemState['scrapedFromUrl']);
        $item->setCollection($this->originalItemState['collection']);
        $item->setImage($this->originalItemState['image']);
        $item->setImageSmallThumbnail($this->originalItemState['imageSmallThumbnail']);
        $item->setImageLargeThumbnail($this->originalItemState['imageLargeThumbnail']);

        foreach ($item->getData() as $datum) {
            if (isset($this->originalDataState[$datum->getId()])) {
                $state = $this->originalDataState[$datum->getId()];
                $datum->setType($state['type']);
                $datum->setLabel($state['label']);
                $datum->setValue($state['value']);
                $datum->setPosition($state['position']);
                $datum->setVisibility($state['visibility']);
                $datum->setCurrency($state['currency']);
                $datum->setChoiceList($state['choiceList']);
                $datum->setImage($state['image']);
                $datum->setImageSmallThumbnail($state['imageSmallThumbnail']);
                $datum->setImageLargeThumbnail($state['imageLargeThumbnail']);
                $datum->setFile($state['file']);
                $datum->setOriginalFilename($state['originalFilename']);
                $datum->setVideo($state['video']);
            }
        }

        $this->clearOriginalState();
    }

    private function clearOriginalState(): void
    {
        $this->originalItemState = [];
        $this->originalDataState = [];
    }
}
