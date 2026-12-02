<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class IdleSessionSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly TokenStorageInterface $tokens, private readonly UrlGeneratorInterface $urls)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // After the firewall (priority 8), before the controller.
        return [KernelEvents::REQUEST => ['onRequest', 7]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || $this->tokens->getToken()?->getUser() === null) {
            return;
        }

        $session = $event->getRequest()->getSession();
        $now = time();
        $lastActivity = $session->get('account_last_activity', $now);
        if ($now - $lastActivity >= 1800) {
            $this->tokens->setToken(null);
            $session->invalidate();
            $session->getFlashBag()->add('error', 'Sesja wygasła po 30 minutach bezczynności. Zaloguj się ponownie.');
            $event->setResponse(new RedirectResponse($this->urls->generate('app_login')));

            return;
        }

        $session->set('account_last_activity', $now);
    }
}
