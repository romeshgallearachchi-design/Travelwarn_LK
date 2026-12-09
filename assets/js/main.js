document.addEventListener('DOMContentLoaded', function () {
    // Close success and error messages automatically after 6 seconds
    document.querySelectorAll('.alert-dismissible').forEach(function (alertBox) {
        setTimeout(function () {
            bootstrap.Alert.getOrCreateInstance(alertBox).close();
        }, 6000);
    });

    // Fill the "send report message" pop-up with the chosen user
    var reportModal = document.getElementById('reportModal');
    if (reportModal) {
        reportModal.addEventListener('show.bs.modal', function (ev) {
            var btn = ev.relatedTarget;
            document.getElementById('reportUserId').value = btn.getAttribute('data-user-id');
            document.getElementById('reportUserName').textContent = btn.getAttribute('data-user-name');
        });
    }
});