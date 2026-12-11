<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

class PendingEventStore
{
    public const FLAG_COOKIE = 's4gtm-pending';
    private const SESSION_KEY = 's4gtm_pending_events';

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function add(DataLayerEvent $event): void
    {
        $session = $this->getSession();
        if ($session === null) {
            return;
        }

        $session->set(self::SESSION_KEY, [...$this->read($session), $event->jsonSerialize()]);
    }

    public function hasPending(): bool
    {
        $session = $this->getSession();

        return $session !== null && $this->read($session) !== [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function pull(): array
    {
        $session = $this->getSession();
        if ($session === null) {
            return [];
        }

        $events = $this->read($session);
        $session->remove(self::SESSION_KEY);

        return $events;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function read(SessionInterface $session): array
    {
        $events = $session->get(self::SESSION_KEY, []);

        return \is_array($events) ? array_values($events) : [];
    }

    private function getSession(): ?SessionInterface
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !StorefrontRequest::isStorefront($request) || !$request->hasSession()) {
            return null;
        }

        return $request->getSession();
    }
}
