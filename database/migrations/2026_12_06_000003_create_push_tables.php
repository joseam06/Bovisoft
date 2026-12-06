<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('push_preferences',function(Blueprint $t){$t->id();$t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();$t->boolean('enabled')->default(false);$t->json('categories');$t->unsignedInteger('lead_minutes')->default(1440);$t->string('timezone',64)->default('America/Bogota');$t->string('preferred_time',5)->nullable();$t->string('quiet_start',5)->nullable()->default('21:00');$t->string('quiet_end',5)->nullable()->default('07:00');$t->boolean('discreet')->default(true);$t->date('planned_through')->nullable();$t->timestamps();});
        Schema::create('push_subscriptions',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->uuid('device_uuid');$t->string('endpoint_hash',64)->unique();$t->text('endpoint');$t->text('public_key');$t->text('auth_key');$t->string('label',80);$t->timestamp('revoked_at')->nullable();$t->timestamp('last_accepted_at')->nullable();$t->timestamps();$t->index(['user_id','revoked_at']);});
        Schema::create('push_deliveries',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignUuid('subscription_id')->constrained('push_subscriptions')->cascadeOnDelete();$t->string('event_key',191);$t->string('category',30);$t->string('title',160);$t->string('target',255);$t->date('event_date')->nullable();$t->timestamp('due_at')->index();$t->string('status',20)->default('pending');$t->unsignedSmallInteger('attempts')->default(0);$t->uuid('claim_uuid')->nullable();$t->timestamp('lease_until')->nullable();$t->timestamp('accepted_at')->nullable();$t->string('last_error',60)->nullable();$t->timestamps();$t->unique(['subscription_id','event_key']);$t->index(['status','due_at']);});
        Schema::create('push_dispatch_state',function(Blueprint $t){$t->string('name',40)->primary();$t->uuid('lease_uuid')->nullable();$t->timestamp('lease_until')->nullable();$t->unsignedBigInteger('last_user_id')->default(0);});
    }
    public function down():void{foreach(['push_deliveries','push_subscriptions','push_preferences','push_dispatch_state'] as $table)Schema::dropIfExists($table);}
};
