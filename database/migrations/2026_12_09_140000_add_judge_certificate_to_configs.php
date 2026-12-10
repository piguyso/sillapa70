<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'judge_certificate_mode')) {
                $table->string('judge_certificate_mode', 20)->default('shared')->after('app_certificate');
            }
            if (! Schema::hasColumn('configs', 'judge_certificate')) {
                $table->string('judge_certificate', 244)->nullable()->after('judge_certificate_mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('configs', 'judge_certificate')) {
                $drop[] = 'judge_certificate';
            }
            if (Schema::hasColumn('configs', 'judge_certificate_mode')) {
                $drop[] = 'judge_certificate_mode';
            }
            if (! empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
