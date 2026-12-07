document.addEventListener("DOMContentLoaded", () => {
  const searchInput = document.querySelector(".search-box");
  const tableRows = document.querySelectorAll("table tbody tr");

  if (!searchInput || tableRows.length === 0) {
    return;
  }

  searchInput.addEventListener("input", () => {
    const query = searchInput.value.trim().toLowerCase();

    tableRows.forEach((row) => {
      const text = row.textContent.toLowerCase();
      row.style.display = text.includes(query) ? "" : "none";
    });
  });
});