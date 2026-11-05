<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRuStorePurchasesTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('ru_store_purchases')) return;
        Schema::create('ru_store_purchases', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_id')->unique();
            $table->string('purchase_id')->nullable();
            $table->string('order_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('product_id');
            $table->string('purpose');
            $table->unsignedBigInteger('target_id');
            $table->string('status');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('ru_store_purchases');
    }
}
