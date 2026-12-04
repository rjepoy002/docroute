<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DocumentAttachment extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['uploaded_by', 'original_filename', 'storage_path', 'mime_type', 'size_bytes', 'source', 'display_order'];

    protected $hidden = ['storage_path'];
}
