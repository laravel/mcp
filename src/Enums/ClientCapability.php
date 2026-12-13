<?php

declare(strict_types=1);

namespace Laravel\Mcp\Enums;

enum ClientCapability: string
{
    case Elicitation = 'elicitation';
    case ElicitationForm = 'elicitation.form';
    case ElicitationUrl = 'elicitation.url';
    case Roots = 'roots';
    case Sampling = 'sampling';
    case SamplingTools = 'sampling.tools';
}
