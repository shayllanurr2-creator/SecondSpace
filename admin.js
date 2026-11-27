const productSearch = document.querySelector("#product-search");
const productRows = [...document.querySelectorAll("#product-table-body tr")];
const resultCount = document.querySelector("#result-count");
const noSearchResults = document.querySelector("#no-search-results");

if (productSearch) {
  productSearch.addEventListener("input", () => {
    const query = productSearch.value.trim().toLocaleLowerCase("id");
    let visibleCount = 0;

    productRows.forEach(row => {
      const visible = row.dataset.search.includes(query);
      row.hidden = !visible;
      if (visible) visibleCount += 1;
    });

    resultCount.textContent = `${visibleCount} barang ditampilkan`;
    if (noSearchResults) noSearchResults.hidden = visibleCount !== 0;
  });
}

document.querySelectorAll(".delete-product-form").forEach(form => {
  form.addEventListener("submit", event => {
    if (!window.confirm("Hapus barang ini dari marketplace?")) {
      event.preventDefault();
    }
  });
});
