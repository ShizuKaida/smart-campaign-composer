<?php

namespace App\Enums;

/**
 * Where a behavior record came from: the seeder or the behavior simulator (D-33).
 */
enum DataSource: string
{
    case Seed = 'seed';
    case Simulator = 'simulator';
}
