<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('message_logs')) {
            return;
        }

        Schema::table('message_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('message_logs', 'event')) {
                $table->string('event', 80)->nullable()->after('context');
            }
            if (! Schema::hasColumn('message_logs', 'client_id')) {
                $table->unsignedBigInteger('client_id')->nullable()->after('template_id');
            }
            if (! Schema::hasColumn('message_logs', 'installation_id')) {
                $table->unsignedBigInteger('installation_id')->nullable()->after('client_id');
            }
            if (! Schema::hasColumn('message_logs', 'provider')) {
                $table->string('provider', 120)->nullable()->after('installation_id');
            }
            if (! Schema::hasColumn('message_logs', 'status_code')) {
                $table->unsignedSmallInteger('status_code')->nullable()->after('status');
            }
            if (! Schema::hasColumn('message_logs', 'response_body')) {
                $table->text('response_body')->nullable()->after('response');
            }
            if (! Schema::hasColumn('message_logs', 'error_message')) {
                $table->text('error_message')->nullable()->after('response_body');
            }
            if (! Schema::hasColumn('message_logs', 'sent_at')) {
                $table->timestamp('sent_at')->nullable()->after('error_message');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('message_logs')) {
            return;
        }

        Schema::table('message_logs', function (Blueprint $table) {
            $columns = ['event', 'client_id', 'installation_id', 'provider', 'status_code', 'response_body', 'error_message', 'sent_at'];
            foreach ($columns as $column) {
                if (Schema::hasColumn('message_logs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
