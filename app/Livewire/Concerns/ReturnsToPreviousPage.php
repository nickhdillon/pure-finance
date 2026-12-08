<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;
use Livewire\Attributes\Computed;

/**
 * For full-page forms: remembers the in-app page the user came from so
 * "Cancel" (and saving an edit) can send them back there instead of to a
 * hard-coded route.
 *
 * The URL is captured once, on the initial page load, and locked so it
 * survives subsequent Livewire requests (e.g. "create another").
 */
trait ReturnsToPreviousPage
{
    #[Locked]
    public ?string $previous_url = null;

    /**
     * Where to go when there is no usable previous page, e.g. the form
     * was opened directly from a bookmark or a new tab.
     */
    abstract protected function fallbackUrl(): string;

    public function mountReturnsToPreviousPage(): void
    {
        $this->previous_url = $this->resolvePreviousUrl();
    }

    #[Computed]
    public function returnUrl(): string
    {
        return $this->previous_url ?? $this->fallbackUrl();
    }

    protected function redirectToPreviousPage(): void
    {
        $this->redirect($this->returnUrl, navigate: true);
    }

    private function resolvePreviousUrl(): ?string
    {
        $previous = request()->headers->get('referer') ?: session()->previousUrl();

        if (! is_string($previous) || $previous === '') {
            return null;
        }

        // Only ever send users back within the app.
        if (parse_url($previous, PHP_URL_HOST) !== request()->getHost()) {
            return null;
        }

        // A reload (or a validation bounce) would otherwise point back at the form itself.
        if (strtok($previous, '?#') === request()->url()) {
            return null;
        }

        return $previous;
    }
}
