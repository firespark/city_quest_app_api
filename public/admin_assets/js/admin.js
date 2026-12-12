$(function () {
    //Initialize Select2 Elements
    $(".select2").select2();

    document.querySelectorAll('[data-quest-fields]').forEach(checkbox => {
        const fields = document.getElementById(checkbox.dataset.questFields);
        const updateFields = () => {
            fields.hidden = fields.disabled = !checkbox.checked;
        };
        checkbox.addEventListener('change', updateFields);
        updateFields();
    });
});
