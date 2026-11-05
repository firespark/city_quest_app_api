<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateGooglePlayPurchaseTables extends Migration
{
    public function up()
    {
        Schema::create('google_play_purchase_intents', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->unsignedBigInteger('user_id');
            $table->string('account_id', 64);
            $table->string('package_name');
            $table->string('product_id');
            $table->string('purpose');
            $table->unsignedBigInteger('target_id');
            $table->timestamps();
        });
        Schema::create('google_play_purchases', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->string('intent_id', 32)->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('package_name');
            $table->string('product_id');
            $table->string('order_id')->nullable();
            $table->string('purpose');
            $table->unsignedBigInteger('target_id');
            $table->timestamp('processed_at');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('google_play_purchases');
        Schema::dropIfExists('google_play_purchase_intents');
    }
}
