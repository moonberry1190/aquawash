const overlay = document.getElementById("modalOverlay");
const openButtons = document.querySelectorAll("[data-open-modal]");
const closeButtons = document.querySelectorAll("[data-close-modal]");

function openModal(mode="add"){
  overlay.classList.add("show");
  const title = document.getElementById("modalTitle");
  title.textContent = mode === "edit" ? "Edit Package" : "Add Package";
}
function closeModal(){ overlay.classList.remove("show"); }

openButtons.forEach(btn=>{
  btn.addEventListener("click", ()=> openModal(btn.dataset.mode || "add"));
});
closeButtons.forEach(btn=>{
  btn.addEventListener("click", closeModal);
});
overlay.addEventListener("click", (e)=>{
  if(e.target === overlay) closeModal();
});
document.addEventListener("keydown", (e)=>{
  if(e.key === "Escape") closeModal();
});