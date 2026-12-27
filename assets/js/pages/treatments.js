/* =========================================================
   Treatment JS of Departments
========================================================= */
function showDetail(title, description, image){
  document.getElementById('detailOverlay').style.display='flex';
  document.getElementById('detailTitle').innerText=title;
  document.getElementById('detailDescription').innerText=description;
  document.getElementById('detailImage').src=image;
}

function closeDetail(){
  document.getElementById('detailOverlay').style.display='none';
}

/* =========================================================
   TEAM JS
========================================================= */

const modal = document.getElementById('doctorModal');

document.querySelectorAll('.team-card').forEach(card=>{
  card.onclick = ()=>{
    document.getElementById('mImage').src = card.dataset.image;
    document.getElementById('mName').innerText = card.dataset.name;
    document.getElementById('mQualification').innerText =
      card.dataset.designation + " | " + card.dataset.qualification;
    document.getElementById('mDescription').innerText = card.dataset.description;
    document.getElementById('mPhone').innerText = card.dataset.phone;
    document.getElementById('mEmail').innerText = card.dataset.email;
    modal.classList.add('active');
  }
});

function closeModal(){
  modal.classList.remove('active');
}