<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('payments', function(Blueprint $t){$t->text('qr_content')->nullable();$t->dateTime('last_checked_at')->nullable();}); }
    public function down(): void { Schema::table('payments', fn(Blueprint $t)=>$t->dropColumn(['qr_content','last_checked_at'])); }
};
