<?php

namespace App\Observers;

use App\Models\File;
use App\Models\Tutorial;
use App\Models\WikiArticle;
use App\Services\StaffDm;
use Illuminate\Database\Eloquent\Model;

/** Meldet neue Einträge an StaffDm; angemeldet im AppServiceProvider für alle Klassen aus StaffDm::KINDS. */
class StaffDmObserver
{
    public function __construct(private StaffDm $dm) {}

    public function created(Model $model): void
    {
        $this->dm->capture($model);
    }

    public function updated(Model $model): void
    {
        if ($model instanceof File && $model->wasChanged('virus_clean') && $model->virus_clean === false) {
            $this->dm->virus($model);
        }
        // Ein geänderter Artikel wartet wieder auf Prüfung. Weitere Änderungen, solange er wartet, melden nichts.
        if (($model instanceof WikiArticle || $model instanceof Tutorial) && $model->wasChanged('status') && $model->status === 'pending') {
            $this->dm->capture($model);
        }
    }
}
