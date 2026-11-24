<?php

namespace App\View\Components\Configuration;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use App\Models\Configuration;

class Input extends Component
{
    /**
     * Create a new component instance.
     */
    public function __construct(public Configuration $configuration)
    {
        //
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.configuration.input');
    }
}
