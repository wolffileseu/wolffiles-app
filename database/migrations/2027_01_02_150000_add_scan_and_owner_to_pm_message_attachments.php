<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datei-Anhänge in privaten Nachrichten. Die Tabelle gab es schon, sie war unbenutzt.
 * Die alte Spalte „type“ (nur „image“) bleibt unbenutzt: die Art der Datei steht in mime_type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pm_message_attachments', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->comment('Absender, für den Speicherplatz je Nutzer');
            $table->string('sha256', 64)->nullable();
            // Ohne Ergebnis gilt eine Datei nie als sauber
            $table->string('scan_status', 10)->default('unchecked')->comment('waiting, clean, infected, unchecked');
            $table->string('scan_result', 200)->nullable();
            $table->timestamp('scanned_at')->nullable()->comment('letzter Versuch');

            $table->index(['user_id', 'purged_at', 'file_size_bytes'], 'pm_attachments_user_storage_index');
            $table->index(['scan_status', 'purged_at', 'scanned_at'], 'pm_attachments_scan_index');
            $table->index('storage_path', 'pm_attachments_path_index');
        });
    }

    public function down(): void
    {
        Schema::table('pm_message_attachments', function (Blueprint $table) {
            $table->dropIndex('pm_attachments_user_storage_index');
            $table->dropIndex('pm_attachments_scan_index');
            $table->dropIndex('pm_attachments_path_index');
            $table->dropColumn(['user_id', 'sha256', 'scan_status', 'scan_result', 'scanned_at']);
        });
    }
};
