import './bootstrap';
// Alpine kommt aus Livewire (inkl. Plugins wie Collapse/Focus/Intersect). Ein eigenes
// "alpinejs" zusätzlich zu starten ergab zwei Alpine-Instanzen ("Detected multiple
// instances of Alpine running") und ein Alpine ohne Collapse-Plugin ([x-collapse]-Warnung).
// Livewire wird dafür per @livewireScriptConfig statt per Auto-Injection eingebunden.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import videoPlayer from './components/video-player';
import dmForm from './components/dm-form';
import { fileListDialog, fileListPage } from './components/file-lists';

window.Alpine = Alpine;

// Register Alpine components
Alpine.data('videoPlayer', videoPlayer);
Alpine.data('dmForm', dmForm);
Alpine.data('fileListDialog', fileListDialog);
Alpine.data('fileListPage', fileListPage);

Livewire.start();
