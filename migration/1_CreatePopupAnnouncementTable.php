<?php

use SLiMS\Table\Schema;
use SLiMS\Table\Blueprint;

class CreatePopupAnnouncementTable extends \SLiMS\Migration\Migration
{
    function up()
    {
        Schema::create('popup_announcement', function (Blueprint $table) {
            $table->engine = 'MyISAM';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->autoIncrement('id');
            $table->string('title', 255)->notNull();
            $table->text('content')->nullable();
            $table->string('image', 255)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->tinynumber('is_active')->notNull()->default(1);
            $table->number('priority')->notNull()->default(0);
            $table->datetime('input_date')->nullable();
            $table->datetime('last_update')->nullable();
        });
    }

    function down()
    {
        Schema::drop('popup_announcement');

        // Remove uploaded images so nothing is left behind.
        $uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
        foreach (glob($uploadDir . DIRECTORY_SEPARATOR . '*') as $file) {
            if (is_file($file) && basename($file) !== 'index.html') {
                @unlink($file);
            }
        }
    }
}
