<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stcecilias_pages', function (Blueprint $table): void {
            $table->string('gallery_heading')->nullable();
            $table->foreignId('highlighted_event_id')->nullable()->constrained('stcecilias_events')->nullOnDelete();
        });

        $visitPage = DB::table('stcecilias_pages')->where('slug', 'planning-your-visit');
        $sections = $visitPage->value('sections');
        if (blank($sections)) {
            return;
        }

        $sections = json_decode($sections, true, flags: JSON_THROW_ON_ERROR);
        $updatedSections = $sections;
        foreach ($updatedSections as &$section) {
            if (isset($section['content'])) {
                $section['content'] = preg_replace(
                    '~(AwarenessSign\.black_\.png["\x27][^>]*>\s*(?:</a>\s*)?(?:</p>\s*)?)<hr\b[^>]*>~i',
                    '$1',
                    $section['content'],
                );
            }
        }

        if ($updatedSections !== $sections) {
            $visitPage->update(['sections' => json_encode($updatedSections, JSON_THROW_ON_ERROR)]);
        }
    }

    public function down(): void
    {
        Schema::table('stcecilias_pages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('highlighted_event_id');
            $table->dropColumn('gallery_heading');
        });
    }
};
