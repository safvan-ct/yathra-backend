// App-style confirm dialog (same look as yathra-app's popup card). Use instead of confirm():
//   if (!(await YDialog.confirm({ title: "Delete this bus?" }))) return;
// Text is set with textContent, so labels from data are safe.
class YDialog {
    static #el = null;

    static #build() {
        if (this.#el) return this.#el;
        const el = document.createElement("div");
        el.id = "yDialog";
        el.className = "y-dialog";
        el.hidden = true;
        el.innerHTML = `
            <div class="y-dialog-card" role="alertdialog" aria-modal="true" aria-labelledby="yDialogTitle" aria-describedby="yDialogText">
                <div class="y-dialog-icon" aria-hidden="true"><i class="ti"></i></div>
                <h2 class="y-dialog-title" id="yDialogTitle"></h2>
                <p class="y-dialog-text" id="yDialogText"></p>
                <div class="y-dialog-actions">
                    <button type="button" class="y-dialog-btn is-cancel" data-y-dialog="cancel"></button>
                    <button type="button" class="y-dialog-btn is-confirm" data-y-dialog="ok"></button>
                </div>
            </div>`;
        document.body.appendChild(el);
        this.#el = el;
        return el;
    }

    static confirm({ title = "Are you sure?", message = "", confirmText = "Delete", cancelText = "Cancel", tone = "bad", icon = "trash" } = {}) {
        const el = this.#build();
        const opener = document.activeElement;
        const card = el.querySelector(".y-dialog-card");
        const ok = el.querySelector('[data-y-dialog="ok"]');
        const cancel = el.querySelector('[data-y-dialog="cancel"]');

        el.querySelector(".y-dialog-icon").className = `y-dialog-icon y-tone-${tone}`;
        el.querySelector(".y-dialog-icon i").className = `ti ti-${icon}`;
        el.querySelector(".y-dialog-title").textContent = title;
        const text = el.querySelector(".y-dialog-text");
        text.textContent = message;
        text.hidden = !message;
        ok.textContent = confirmText;
        ok.className = `y-dialog-btn is-confirm is-${tone}`;
        cancel.textContent = cancelText;

        el.hidden = false;
        requestAnimationFrame(() => el.classList.add("is-open"));
        // Destructive: start on Cancel so Enter never deletes by accident.
        (tone === "bad" ? cancel : ok).focus();

        return new Promise((resolve) => {
            const close = (result) => {
                el.classList.remove("is-open");
                el.removeEventListener("click", onClick);
                document.removeEventListener("keydown", onKey, true);
                setTimeout(() => { el.hidden = true; }, 200);
                if (opener && typeof opener.focus === "function") opener.focus();
                resolve(result);
            };
            const onClick = (e) => {
                if (e.target === ok) close(true);
                else if (e.target === cancel || !card.contains(e.target)) close(false);
            };
            const onKey = (e) => {
                if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); close(false); }
                else if (e.key === "Tab") { // keep focus inside the two buttons
                    e.preventDefault();
                    (document.activeElement === ok ? cancel : ok).focus();
                }
            };
            el.addEventListener("click", onClick);
            document.addEventListener("keydown", onKey, true);
        });
    }
}
window.YDialog = YDialog;

// "buses" -> "bus" for dialog titles
const Y_RESOURCE_LABELS = {
    buses: "bus", cities: "city", depots: "depot", districts: "district", operators: "operator", permissions: "permission",
    customers: "customer", roles: "role", staffs: "staff member", states: "state", stations: "station", "transit-routes": "route", trips: "trip",
};

class CRUD {
    static resource = null;
    static modalSize = ""; // "" = Bootstrap default (md, 500px); "sm" | "lg" | "xl"

    // size: pass "xl" for wide editors (routes, trips); simple forms use the default md modal.
    static setResource(name, size = "") {
        this.resource = name;
        this.modalSize = size;
    }

    static loadDataTable(columns, tableId = "dataTable", rowColor = false) {
        let resource = this.resource;

        let options = {
            processing: true,
            serverSide: true,
            deferRender: true,
            destroy: true,
            responsive: true,

            ajax: {
                url: `${window.APP_URL}/backend/${resource}/datatable`,
                data: function (d) {
                    d.filter = $("#getFilter").length
                        ? $("#getFilter").val()
                        : null;
                },
            },

            columns: columns,

            columnDefs: [{ targets: "_all", className: "text-center" }],
        };

        if (rowColor) {
            options.createdRow = function (row, data) {
                $(row)
                    .removeClass("row-new row-opened row-closed")
                    .addClass(`row-${data.status}`);
            };
        }

        return $(`#${tableId}`).DataTable(options);
    }

    static open(id = 0, attributeId = "") {
        toastr.clear();
        let resource = this.resource;

        // "Edit operator" / "Add bus" (singular label; raw name when not mapped)
        const label = Y_RESOURCE_LABELS[resource] || resource;
        $("#crudTitle").html(
            id
                ? `Edit ${label} <span id="infoMore"></span>`
                : `Add ${label} <span id="infoMore"></span>`,
        );
        $("#crudBody").html("Loading...");

        // Load fields partial from controller
        let formUrl = attributeId
            ? `${window.APP_URL}/backend/${resource}/form/${id}/${attributeId}`
            : `${window.APP_URL}/backend/${resource}/form/${id}`;

        $("#crudBody").load(formUrl, function () {
            let img = $("#imagePreview");

            // show only if value exists
            if (img.attr("src")) {
                img.removeClass("d-none");
            }
        });

        $("#crudModal .modal-dialog")
            .removeClass("modal-sm modal-lg modal-xl")
            .addClass(this.modalSize ? `modal-${this.modalSize}` : "");
        $("#crudModal").modal("show");

        $("#crudForm")
            .off("submit")
            .on("submit", function (e) {
                e.preventDefault();
                CRUD.save("dataTable", attributeId);
            });
    }

    static save(table = "dataTable", attributeId = "") {
        toastr.clear();
        let resource = this.resource;

        let form = document.getElementById("crudForm");
        let formData = new FormData(form);
        let id = formData.get("id");

        let createUrl = attributeId
            ? `${window.APP_URL}/backend/${resource}/${attributeId}`
            : `${window.APP_URL}/backend/${resource}`;
        let url = id && id > 0 ? `${window.APP_URL}/backend/${resource}/${id}` : createUrl;

        formData.append("_method", id && id > 0 ? "PUT" : "POST");

        $.ajax({
            url: url,
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                Accept: "application/json",
                "X-CSRF-TOKEN": document.querySelector(
                    "meta[name='csrf-token']",
                ).content,
            },
            success: function (res) {
                toastr.success(res.message || "Success");
                $("#crudModal").modal("hide");

                // Refresh Datatable safely
                $(`#${table}`).DataTable().ajax.reload(null, false);
            },
            error: function (xhr) {
                if (xhr.status === 422) {
                    // Laravel validation errors
                    $.each(xhr.responseJSON.errors, function (key, messages) {
                        toastr.error(messages[0]);
                    });
                } else {
                    toastr.error(
                        xhr.responseJSON?.message ||
                            "Server error. Please try again.",
                    );
                }
            },
            complete: function () {
                hideLoader();
            },
        });
    }

    static async delete(id, table = "dataTable") {
        let resource = this.resource;
        toastr.clear();

        const label = Y_RESOURCE_LABELS[resource] || "item";
        const sure = await YDialog.confirm({
            title: `Delete this ${label}?`,
            message: "This can't be undone.",
            confirmText: "Delete",
        });
        if (!sure) return;

        fetch(`${window.APP_URL}/backend/${resource}/${id}`, {
            method: "DELETE",
            headers: {
                Accept: "application/json",
                "X-CSRF-TOKEN": document.querySelector(
                    "meta[name='csrf-token']",
                ).content,
            },
        })
            .then(async (r) => ({ ok: r.ok, res: await r.json().catch(() => ({})) }))
            .then(({ ok, res }) => {
                if (!ok) {
                    toastr.error(res.message || "Could not delete. Please try again.");
                    return;
                }
                toastr.success(res.message);
                $(`#${table}`).DataTable().ajax.reload(null, false);
            })
            .catch(() => toastr.error("Cannot reach the server. Please try again."));
    }

    static toggleStatus(id, field = "is_active", dataTableId = "dataTable") {
        let resource = this.resource;
        toastr.clear();

        showLoader();

        fetch(`${window.APP_URL}/backend/${resource}/toggle-status/${id}`, {
            method: "PATCH",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-CSRF-TOKEN": document.querySelector(
                    "meta[name='csrf-token']",
                ).content,
            },
            body: JSON.stringify({
                column: field,
            }),
        })
            .then((r) => r.json())
            .then((res) => {
                toastr.success(res.message);
                $(`#${dataTableId}`).DataTable().ajax.reload(null, false);
            })
            .catch(() => toastr.error("Network error"))
            .finally(() => hideLoader());
    }

    // reusable toggle column: a clickable status pill (icon + word, never colour alone)
    static columnToggleStatus(field = "is_active", table = "dataTable") {
        return {
            data: field,
            orderable: false,
            searchable: false,
            render: (data, type, row) => {
                const label = data ? "Active" : "Inactive";
                const tone = data ? "y-tone-good" : "y-tone-bad";
                const icon = data ? "ti-circle-check" : "ti-circle-x";
                const next = data ? "deactivate" : "activate";

                return `<button type="button" class="btn p-0 border-0 bg-transparent" title="Click to ${next}" aria-label="${label}. Click to ${next}" onclick="CRUD.toggleStatus(${row.id}, '${field}', '${table}')"><span class="y-pill ${tone}"><i class="ti ${icon}"></i>${label}</span></button>`;
            },
        };
    }

    // reusable action buttons column: labelled icon buttons.
    // edit: true = open the modal form; a URL string with ":id" = link to a full-page editor; false = no edit button.
    static columnActions(
        edit = true,
        del = true,
        table = "dataTable",
        attributeId = "",
    ) {
        return {
            data: null, // action is not from DB
            orderable: false,
            searchable: false,
            render: (data, type, row) => {
                return `<div class="btn-group">
                    ${
                        typeof edit === "string"
                            ? `<a class="btn btn-sm btn-light-primary" title="Edit" aria-label="Edit" href="${edit.replace(":id", row.id)}"><i class="ti ti-edit"></i></a>`
                            : edit
                              ? `<button type="button" class="btn btn-sm btn-light-primary" title="Edit" aria-label="Edit" onclick="CRUD.open(${row.id}, ${attributeId})"><i class="ti ti-edit"></i></button>`
                              : ""
                    }
                    ${
                        del
                            ? `<button type="button" class="btn btn-sm btn-light-danger" title="Delete" aria-label="Delete" onclick="CRUD.delete(${row.id}, '${table}')"><i class="ti ti-trash"></i></button>`
                            : ""
                    }
                </div>`;
            },
        };
    }

    // reusable ajax choices initialization
    static initAjaxChoices(element, fetchUrl, placeholder = "Search...") {
        if (typeof Choices === "undefined" || !element) return null;

        const choice = new Choices(element, {
            searchEnabled: true,
            itemSelectText: "",
            placeholderValue: placeholder,
            searchResultLimit: 50,
        });

        let searchTimeout;
        element.addEventListener("search", function (event) {
            const searchTerm = event.detail.value;
            if (searchTerm.length >= 2) {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    fetch(`${fetchUrl}${fetchUrl.includes("?") ? "&" : "?"}q=${encodeURIComponent(searchTerm)}`)
                        .then((response) => response.json())
                        .then((data) => {
                            choice.clearChoices();
                            choice.setChoices(data, "value", "label", true);
                        })
                        .catch((err) =>
                            console.error("Choices AJAX error", err),
                        );
                }, 300);
            }
        });

        return choice;
    }
}
