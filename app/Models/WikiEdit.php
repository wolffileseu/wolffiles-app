<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Vorgeschlagene Änderung an einem veröffentlichten Artikel. Er bleibt online, bis das Team sie übernimmt. */
class WikiEdit extends Model
{
    protected $fillable = [
        'wiki_article_id', 'user_id', 'locale', 'title', 'wikitext', 'wiki_category_id', 'change_summary', 'status', 'reviewed_by',
    ];

    public function article()
    {
        return $this->belongsTo(WikiArticle::class, 'wiki_article_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approve(int $reviewer): void
    {
        DB::transaction(function () use ($reviewer) {
            WikiRevision::as($this->user_id, $this->change_summary, function () use ($reviewer) {
                $this->article->fill(['approved_by' => $reviewer, 'wiki_category_id' => $this->wiki_category_id ?? $this->article->wiki_category_id])->save();
                $this->article->writeText($this->locale, ['title' => $this->title, 'wikitext' => $this->wikitext]);
            });
            $this->update(['status' => 'approved', 'reviewed_by' => $reviewer]);
        });
    }

    public function reject(int $reviewer): void
    {
        $this->update(['status' => 'rejected', 'reviewed_by' => $reviewer]);
    }
}
