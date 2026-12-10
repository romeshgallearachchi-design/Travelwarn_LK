document.addEventListener('DOMContentLoaded', function () {
    // Close success and error messages automatically after 6 seconds
    document.querySelectorAll('.alert-dismissible').forEach(function (alertBox) {
        setTimeout(function () {
            bootstrap.Alert.getOrCreateInstance(alertBox).close();
        }, 6000);
    });

    // Admin: fill the "send report message" pop-up with the chosen user
    var reportModal = document.getElementById('reportModal');
    if (reportModal) {
        reportModal.addEventListener('show.bs.modal', function (ev) {
            var btn = ev.relatedTarget;
            document.getElementById('reportUserId').value = btn.getAttribute('data-user-id');
            document.getElementById('reportUserName').textContent = btn.getAttribute('data-user-name');
        });
    }

    // Guest clicks "Reserve": the login pop-up links remember the booking page
    var loginModal = document.getElementById('loginModal');
    if (loginModal) {
        loginModal.addEventListener('show.bs.modal', function (ev) {
            var next = ev.relatedTarget.getAttribute('data-next');
            loginModal.querySelectorAll('[data-base]').forEach(function (a) {
                a.href = a.getAttribute('data-base') + '?next=' + encodeURIComponent(next);
            });
        });
    }

    // Sort box submits its form when changed
    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });

    // Check-out must be after check-in
    document.querySelectorAll('input[name="check_in"]').forEach(function (ci) {
        var co = ci.form.querySelector('input[name="check_out"]');
        if (!co) return;
        function sync() {
            if (!ci.value) return;
            var d = new Date(ci.value + 'T00:00:00');
            d.setDate(d.getDate() + 1);
            var min = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            co.min = min;
            if (co.value && co.value < min) co.value = min;
        }
        ci.addEventListener('change', sync);
        sync();
    });
});