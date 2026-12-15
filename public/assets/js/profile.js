(() => {
 'use strict';
 const form=document.querySelector('#profile-form');
 form.addEventListener('submit',async event=>{
  event.preventDefault();
  const loading=MeroActionLoading.start(form.querySelector('[type="submit"]'),'Saving…');
  if(!loading)return;
  const error=document.querySelector('#profile-error');error.textContent='';
  try {const result=await MeroApi.post('profile/save',{full_name:form.elements.full_name.value});
   const name=result.data.full_name;
   const initial=Array.from(name)[0].toUpperCase();
   document.querySelector('.profile-trigger__name').textContent=name;
   document.querySelector('.profile-trigger__avatar').textContent=initial;
   document.querySelector('.profile-trigger').setAttribute('aria-label','Profile menu for '+name);
   document.querySelector('#profile-summary-name').textContent=name;
   document.querySelector('#profile-summary-avatar').textContent=initial;
   MeroToast.show('Profile saved.','success');
  }catch(e){error.textContent=e.message||'Unable to save profile.';MeroToast.show(error.textContent,'error');}
  finally{loading.finish();}
 });
 const dialog=document.querySelector('#password-dialog');
 const passwordForm=document.querySelector('#password-form');
 const opener=document.querySelector('#open-password-dialog');
 let savingPassword=false;
 function hidePasswords(){
  dialog.querySelectorAll('[data-password-toggle]').forEach(button=>{
   const input=document.getElementById(button.getAttribute('aria-controls'));
   input.type='password';button.setAttribute('aria-pressed','false');
   button.setAttribute('aria-label','Show '+input.labels[0].textContent.toLowerCase());
  });
 }
 opener.addEventListener('click',()=>dialog.showModal());
 dialog.querySelectorAll('[data-password-close]').forEach(button=>button.addEventListener('click',()=>{
  if(!savingPassword)dialog.close();
 }));
 dialog.addEventListener('cancel',event=>{if(savingPassword)event.preventDefault();});
 dialog.addEventListener('close',()=>{passwordForm.reset();hidePasswords();opener.focus();});
 dialog.querySelectorAll('[data-password-toggle]').forEach(button=>button.addEventListener('click',()=>{
  const input=document.getElementById(button.getAttribute('aria-controls'));
  const visible=input.type==='password';input.type=visible?'text':'password';
  button.setAttribute('aria-pressed',String(visible));
  button.setAttribute('aria-label',(visible?'Hide ':'Show ')+input.labels[0].textContent.toLowerCase());
 }));
 passwordForm.addEventListener('submit',async event=>{
  event.preventDefault();
  if(savingPassword)return;
  const loading=MeroActionLoading.start(passwordForm.querySelector('[type="submit"]'),'Changing…');
  if(!loading)return;
  savingPassword=true;
  dialog.querySelectorAll('[data-password-close]').forEach(button=>{button.disabled=true;});
  try{await MeroApi.post('profile/password',Object.fromEntries(new FormData(passwordForm)));passwordForm.reset();dialog.close();MeroToast.show('Password changed.','success');}
  catch(error){MeroToast.show(error.message||'Password change failed.','error');}
  finally{
   savingPassword=false;loading.finish();
   dialog.querySelectorAll('[data-password-close]').forEach(button=>{button.disabled=false;});
  }
 });
})();
