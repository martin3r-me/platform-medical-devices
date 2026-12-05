<?php

use Platform\MedicalDevices\Livewire\Dashboard;
use Platform\MedicalDevices\Livewire\Devices;
use Platform\MedicalDevices\Livewire\Inbox;
use Platform\MedicalDevices\Livewire\Worklist;

Route::get('/', Dashboard::class)->name('medical-devices.dashboard');

Route::get('/inbox', Inbox\Index::class)->name('medical-devices.inbox.index');

Route::get('/worklist', Worklist\Index::class)->name('medical-devices.worklist.index');

Route::get('/devices', Devices\Index::class)->name('medical-devices.devices.index');
