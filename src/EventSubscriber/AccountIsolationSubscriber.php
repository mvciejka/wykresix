<?php

namespace App\EventSubscriber;

use App\Entity\Uzytkownik;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use App\Security\AccountDataFilter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[AsDoctrineListener(event: Events::onFlush)]
final class AccountIsolationSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Security $security, private readonly EntityManagerInterface $em)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'onController', KernelEvents::RESPONSE => 'onResponse'];
    }

    public function onController(ControllerEvent $event): void
    {
        $user = $this->security->getUser();
        // An EntityManager may survive between requests in long-running runtimes.
        $filters = $this->em->getFilters();
        if ($filters->isEnabled('account_data')) {
            $filters->disable('account_data');
        }
        $filter = $filters->enable('account_data');
        if ($user instanceof Uzytkownik) {
            $filter->setParameter('user_id', $user->getId(), Types::INTEGER);
        }
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $em = $event->getObjectManager();
        $uow = $em->getUnitOfWork();
        $user = $this->security->getUser();
        foreach (array_merge($uow->getScheduledEntityInsertions(), $uow->getScheduledEntityUpdates(), $uow->getScheduledEntityDeletions()) as $entity) {
            $metadata = $em->getClassMetadata($entity::class);
            $field = AccountDataFilter::ownerField($metadata->getName());
            if ($field === null) {
                continue;
            }
            // During onFlush, Doctrine's original data may already contain the
            // new value. The changeset preserves the previous owner.
            $originalOwner = $uow->getEntityChangeSet($entity)[$field][0]
                ?? $uow->getOriginalEntityData($entity)[$field]
                ?? null;
            if (!$user instanceof Uzytkownik
                || $metadata->getFieldValue($entity, $field) !== $user->getId()
                || ($originalOwner !== null && $originalOwner !== $user->getId())) {
                throw new AccessDeniedException('Nie masz dostępu do danych tego konta.');
            }
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        $event->getResponse()->headers->set('Cache-Control', 'no-store, private');
        $event->getResponse()->headers->set('Referrer-Policy', 'no-referrer');
    }
}
