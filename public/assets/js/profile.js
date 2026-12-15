(() => {
 const form=document.querySelector('#profile-form');
 form.addEventListener('submit',async event=>{
  event.preventDefault();
  const loading=MeroActionLoading.start(form.querySelector('button'),'Saving…');
  const error=document.querySelector('#profile-error');error.textContent='';
  try {const result=await MeroApi.post('profile/save',{full_name:form.elements.full_name.value});
   const name=result.data.full_name;
   document.querySelector('.profile-trigger__name').textContent=name;
   document.querySelector('.profile-trigger__avatar').textContent=Array.from(name)[0].toUpperCase();
   document.querySelector('.profile-trigger').setAttribute('aria-label','Profile menu for '+name);
   MeroToast.show('Profile saved.','success');
  }catch(e){error.textContent=e.message||'Unable to save profile.';MeroToast.show(error.textContent,'error');}
  finally{loading?.finish();}
 });
})();
document.querySelector('#password-form').addEventListener('submit',async event=>{
 event.preventDefault();const form=event.currentTarget;
 const loading=MeroActionLoading.start(form.querySelector('button'),'Changing…');
 try{await MeroApi.post('profile/password',Object.fromEntries(new FormData(form)));form.reset();MeroToast.show('Password changed.','success');}
 catch(error){MeroToast.show(error.message||'Password change failed.','error');}finally{loading?.finish();}
});
