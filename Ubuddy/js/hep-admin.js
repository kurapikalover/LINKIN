// const button = document.getElementById('archive-btn');
// const info = document.getElementById('info');

// button.addEventListener('click', function() {
//     info.style.display = 'none'; // Completely removes it from the layout
// });

const searchInput = document.getElementById("requestSearch");
const typeSelect  = document.getElementById("requestTypeFilter");
const filterBtn   = document.getElementById("requestFilterBtn");
const panel       = document.getElementById("requestFilterPanel");
const resetBtn    = document.getElementById("requestFilterReset");
const noMatch     = document.getElementById("requestNoMatch");
const cards       = document.querySelectorAll(".pending-request .request-content");

// Show or hide cards based on the search text and the chosen type
function applyFilter() {
  const query = searchInput.value.trim().toLowerCase();
  const type  = typeSelect.value;
  let shown = 0;

  cards.forEach(card => {
    const typeOk = type === "all" || card.dataset.type === type;

    // search only the title and sub-title, so words like "Approve" in the
    // hidden form don't match every card
    const text = [card.querySelector("h3"), card.querySelector("h5")]
      .map(el => el ? el.textContent : "")
      .join(" ")
      .toLowerCase();
    const textOk = query === "" || text.includes(query);

    card.hidden = !(typeOk && textOk);
    if (!card.hidden) shown++;
  });

  // "no match" message only when there are cards but none are visible
  noMatch.hidden = !(cards.length > 0 && shown === 0);
}

searchInput.addEventListener("input", applyFilter);
typeSelect.addEventListener("change", applyFilter);

// the filter icon opens and closes the panel
filterBtn.addEventListener("click", () => {
  panel.hidden = !panel.hidden;
  filterBtn.setAttribute("aria-expanded", String(!panel.hidden));
});

resetBtn.addEventListener("click", () => {
  searchInput.value = "";
  typeSelect.value = "all";
  applyFilter();
});