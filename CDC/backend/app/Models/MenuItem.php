<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Upgrade 3.9: one menu entry of one role's portal (see config/menus.php and App\Services\MenuService). */
class MenuItem extends Model
{
    protected $fillable = ['enabled'];

    protected $casts = [
        'api' => 'array',
        'exact' => 'boolean',
        'locked' => 'boolean',
        'enabled' => 'boolean',
    ];
}
