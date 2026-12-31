function showLoader() {
    document.getElementById("backdrop-loader").style.display = "flex";
}

function hideLoader() {
    document.getElementById("backdrop-loader").style.display = "none";
}

toastr.options = {
    // closeButton: true,
    progressBar: true,
    positionClass: "toast-top-right", // Top-right, bottom-left, etc.
    timeOut: 5000, // 5 seconds
};

// Status Change
function updateStatus(url, token, table = "dataTable") {
    toastr.clear();
    showLoader();

    $.ajax({
        url: url,
        type: "PATCH",
        data: {
            _token: token,
        },
        success: function (res, status) {
            if (status == "success") {
                $(`#${table}`).DataTable().ajax.reload(null, false);
                toastr.success(res.message);
            } else {
                toastr.error(res.message || "An unexpected error occurred");
            }
        },
        error: function (xhr) {
            toastr.error(
                xhr.responseJSON?.message || "Server error. Please try again."
            );
        },
        complete: function () {
            hideLoader();
        },
    });
}
