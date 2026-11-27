<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class State extends Model
{
    protected $table = 'state';

    protected $fillable = ['lgd_code', 'name', 'local_name', 'type'];

    public function sites()
    {
        return $this->hasMany(Site::class);
    }
}
