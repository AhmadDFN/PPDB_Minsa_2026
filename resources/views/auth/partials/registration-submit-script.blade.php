<script>
    const registrationForm = document.querySelector('[data-registration-form]');
    const sendButton = registrationForm.querySelector('button[type="submit"]');
    const progressText = registrationForm.querySelector('p[role="status"]');
    registrationForm.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (sendButton.disabled) return event.preventDefault();
        sendButton.disabled = true;
        progressText.hidden = false;
    });
    window.addEventListener('pageshow', () => {
        sendButton.disabled = false;
        progressText.hidden = true;
    });
</script>
