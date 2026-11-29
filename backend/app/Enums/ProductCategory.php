<?php

namespace App\Enums;

enum ProductCategory: string
{
    case Electronics = 'electronics';
    case Beauty = 'beauty';
    case Home = 'home';
    case Fashion = 'fashion';
    case ShoesAndAccessories = 'shoes_and_accessories';
    case Sports = 'sports';
    case Groceries = 'groceries';
}
