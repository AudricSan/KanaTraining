import { initTheme } from './theme.js';
import { initExercise } from './exercise.js';
import { initHome } from './home.js';
import { initGuestProgress, initProgressImport } from './progress.js';

document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initExercise();
    initHome();
    initGuestProgress();
    initProgressImport();
});
