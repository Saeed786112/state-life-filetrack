
document.addEventListener("DOMContentLoaded", function () {

    console.log("Digital File Tracking System loaded successfully.");

    const links = document.querySelectorAll(".sidebar nav a");

    links.forEach(function (link) {

        link.addEventListener("click", function () {

            console.log("Opening: " + link.textContent.trim());

        });

    });

});
