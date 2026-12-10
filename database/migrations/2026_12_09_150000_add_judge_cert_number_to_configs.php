<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'judge_cert_prefix')) {
                $table->string('judge_cert_prefix', 100)->nullable()->after('judge_certificate');
            }
            if (! Schema::hasColumn('configs', 'judge_cert_start')) {
                $table->string('judge_cert_start', 20)->nullable()->after('judge_cert_prefix');
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('configs', 'judge_cert_start')) {
                $drop[] = 'judge_cert_start';
            }
            if (Schema::hasColumn('configs', 'judge_cert_prefix')) {
                $drop[] = 'judge_cert_prefix';
            }
            if (! empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
