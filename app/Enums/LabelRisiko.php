<?php

namespace App\Enums;

enum LabelRisiko: string
{
    case Aman = 'aman';
    case Waspada = 'waspada';
    case Berisiko = 'berisiko';
}
