<?php

namespace App\Services;

class KwycReferenceRenderer
{
    public function __construct(private WorkPlanRenderer $renderer) {}

    public function render(): string
    {
        return $this->renderer->render();
    }
}
