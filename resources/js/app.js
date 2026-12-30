import { examApp } from './exam-app';

const registerExamApp = () => {
    window.Alpine?.data('examApp', examApp);
};

document.addEventListener('alpine:init', registerExamApp);

if (window.Alpine) {
    registerExamApp();
}
