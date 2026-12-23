<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** API Monitor: server requests + third-party calls, and browser events (errors, external calls, page load). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_monitor_logs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);                 // inbound | outbound
            $table->string('source', 10);               // web | api | console | browser
            $table->string('service', 40)->nullable();  // third-party service key
            $table->string('method', 10);
            $table->string('endpoint', 255);            // route pattern or host/path (never a query string)
            $table->unsignedSmallInteger('status')->nullable();
            $table->unsignedInteger('duration_ms');
            $table->string('outcome', 10);              // ok | slow | bad | failed | timeout
            $table->string('error', 500)->nullable();
            $table->text('excerpt')->nullable();        // failed responses only, masked, max 1000 chars
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('page', 255)->nullable();    // route the call was made from
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['kind', 'endpoint', 'created_at']);
        });

        Schema::create('api_monitor_client_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 12);                 // js | promise | network | pageload
            $table->string('message', 500)->nullable();
            $table->string('page', 255)->nullable();    // path only
            $table->string('action', 255)->nullable();  // last click before the event
            $table->string('api', 255)->nullable();     // failed call (host/path, no query)
            $table->unsignedSmallInteger('status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_monitor_client_events');
        Schema::dropIfExists('api_monitor_logs');
    }
};
