<?php

declare(strict_types=1);

namespace Studstash;

/**
 * The endpoints behind public/wishlist-api.php (#27, lists #133). Every action works on the list named
 * in `list` (default: the first list). `list` (GET) is open; `add` and `create` (a new list) are allowed in
 * simple mode too (they only add a line); `remove`, `got`, `rename` and `delete_list` need advanced mode. Changes need POST with the X-Studstash header from the same origin.
 */
final class WishlistApi
{
    /** @param ?\Closure(): bool $wake starts the queue worker */
    public function __construct(
        private readonly Wishlist $wishlist,
        private readonly Library $library,
        private readonly VariantCatalog $catalog,
        private readonly Queue $queue,
        private readonly Log $log,
        private readonly ?Mode $mode = null,
        private readonly ?\Closure $wake = null,
    ) {
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $cookie
     * @param array<string, mixed> $get the list can be named in the address of a GET
     */
    public function handle(string $method, string $action, array $post, array $server, array $cookie = [], array $get = []): Response
    {
        $actions = ['list', 'add', 'remove', 'got', 'create', 'rename', 'delete_list'];
        if (!in_array($action, $actions, true)) {
            return Response::json(404, ['ok' => false, 'error' => 'Unknown action']);
        }
        $slug = trim((string) ($post['list'] ?? $get['list'] ?? Wishlist::DEFAULT));
        $list = Wishlist::validSlug($slug) ? $this->wishlist->forList($slug) : null;
        if ($action === 'list') {
            if ($list === null || !$list->exists()) {
                return Response::json(404, ['ok' => false, 'error' => 'There is no such list', 'kind' => 'unknown_list']);
            }
            return Response::json(200, ['ok' => true, 'list' => $slug, 'lists' => $list->lists(), 'items' => $list->items($this->library, $this->catalog, $this->queue)]);
        }
        if ($method !== 'POST') {
            return Response::json(405, ['ok' => false, 'error' => 'POST required']);
        }
        if (!Api::sameOrigin($server)) {
            return Response::json(403, ['ok' => false, 'error' => 'Cross-site request refused']);
        }
        // adding a wish or a list only adds a line; the rest changes or deletes what is there
        if (!in_array($action, ['add', 'create'], true) && $this->mode !== null && !$this->mode->advanced($cookie)) {
            return Response::json(403, ['ok' => false, 'error' => 'Not allowed in simple mode. Switch to advanced mode in the menu.', 'kind' => 'simple_mode']);
        }
        if ($action === 'create') {
            $r = $this->wishlist->create((string) ($post['name'] ?? ''));
            return $r['ok'] ? Response::json(200, ['ok' => true, 'list' => $r['slug']]) : Response::json(400, ['ok' => false, 'error' => (string) $r['error'], 'kind' => 'invalid']);
        }
        if ($list === null || !$list->exists()) {
            return Response::json(404, ['ok' => false, 'error' => 'There is no such list', 'kind' => 'unknown_list']);
        }
        if ($action === 'rename') {
            return $list->rename((string) ($post['name'] ?? '')) ? Response::json(200, ['ok' => true]) : Response::json(400, ['ok' => false, 'error' => 'The list needs a name', 'kind' => 'invalid']);
        }
        if ($action === 'delete_list') {
            return $list->deleteList() ? Response::json(200, ['ok' => true]) : Response::json(400, ['ok' => false, 'error' => 'The first list cannot be deleted', 'kind' => 'invalid']);
        }
        $raw = trim((string) ($post['set_id'] ?? ''));
        $id = SetId::parse($raw);
        if ($id === null) {
            return Response::json(400, ['ok' => false, 'error' => $raw === '' ? 'No set ID given' : "Invalid set id: $raw", 'kind' => 'invalid']);
        }
        return match ($action) {
            'add' => $this->add($list, $id, (string) ($post['name'] ?? ''), (string) ($post['note'] ?? '')),
            'remove' => $this->remove($list, $id),
            default => $this->got($list, $id),
        };
    }

    private function add(Wishlist $list, SetId $id, string $name, string $note): Response
    {
        if ($id->brand !== 'lego') {
            return Response::json(400, ['ok' => false, 'error' => 'Only LEGO set numbers can be put on the wishlist', 'kind' => 'brand']);
        }
        if ($this->library->dirOf($id) !== null || $this->library->dirOf($this->otherSpelling($id) ?? $id) !== null) {
            return Response::json(409, ['ok' => false, 'error' => "{$id->id()} is in the collection already", 'kind' => 'owned']);
        }
        $variants = $id->variant() === null ? $this->catalog->variants($id->baseNumber()) : [];
        if (count($variants) > 1) {
            $names = implode(', ', array_map(fn (SetCandidate $c): string => $c->id->number . ' ' . $c->name, $variants));
            return Response::json(409, ['ok' => false, 'error' => "Several sets share this number, type it with the variant: $names", 'kind' => 'needs_choice', 'choices' => array_map(fn (SetCandidate $c): array => $c->toArray(), $variants)]);
        }
        $r = $list->add($id, $name, $note);
        return $r['ok'] ? Response::json(200, ['ok' => true, 'id' => $r['id'], 'duplicate' => $r['duplicate']]) : Response::json(500, ['ok' => false, 'error' => (string) $r['error'], 'kind' => 'failed']);
    }

    private function remove(Wishlist $list, SetId $id): Response
    {
        return Response::json(200, ['ok' => true, 'removed' => $list->remove($id->id())]);
    }

    /** The set arrived: queue the download; the worker takes the set off the list when it is in the collection. */
    private function got(Wishlist $list, SetId $id): Response
    {
        if (!in_array($id->id(), array_column($list->read(), 'id'), true)) {
            return Response::json(404, ['ok' => false, 'error' => "{$id->id()} is not on this list", 'kind' => 'unknown']);
        }
        if ($this->library->dirOf($id) !== null) {
            $list->removeEverywhere($id->id());
            return Response::json(200, ['ok' => true, 'owned' => true]);
        }
        $job = $this->queue->enqueue($id->id(), 'wishlist');
        if (!$job['ok']) {
            return Response::json(500, ['ok' => false, 'error' => (string) $job['error'], 'kind' => 'failed']);
        }
        if (!$job['duplicate'] && $this->wake !== null && !($this->wake)()) {
            $this->log->line('wishlist', 'the queue worker could not be started');
        }
        $this->log->line($id->id(), 'wishlist: got it, queued');
        return Response::json(200, ['ok' => true, 'queued' => true, 'job' => $job['id']]);
    }

    /** "6080" and "6080-1" are the same set when written the other way. */
    private function otherSpelling(SetId $id): ?SetId
    {
        return $id->variant() === null ? SetId::parse($id->number . '-1') : ($id->variant() === '1' ? SetId::parse($id->baseNumber()) : null);
    }
}
