<div class="second-el d--none">
     <div class="container">
         <div class="row justify-content-center">
             <div class="col-lg-8">
                 <div class="card">
                     <div class="card-body">
                         <ol class="sr-steps" aria-label="خطوات التسجيل"><li class="is-done"><b><i class="bi bi-check-lg" aria-hidden="true"></i></b><span>بيانات الدخول</span></li><li class="is-active" aria-current="step"><b>2</b><span>بيانات المتجر</span></li></ol>
                         <h3 class="mb-1 text-capitalize">{{ translate('create_an_account') }}</h3>
                         <p class="sr-lead">آخر خطوة: عرّفنا بنفسك وبمتجرك.</p>
                         <div class="border p-3 p-xl-4 rounded">
                             <h4 class="mb-3 text-capitalize">{{ translate('vendor_information') }}</h4>

                             <div class="row">
                                 <div class="col-sm-6">
                                     <div class="form-group mb-4">
                                         <label class="mb-2 text-capitalize"
                                             for="f_name">{{ translate('first_name') }}
                                             <span class="text-danger">*</span></label>
                                         <input class="form-control" type="text" name="f_name"
                                             placeholder="{{ translate('ex') . ': ' . translate('Jhone') }}" required>
                                     </div>
                                     <div class="form-group mb-4">
                                         <label class="mb-2 text-capitalize" for="l_name">
                                             {{ translate('last_name') }}
                                             <span class="text-muted fs-12">({{ translate('optional') }})</span>
                                         </label>
                                         <input class="form-control" type="text" name="l_name"
                                             placeholder="{{ translate('ex') . ': ' . translate('Doe') }}">
                                     </div>
                                 </div>
                                 <div class="col-sm-6">
                                     <div class="">
                                         <div class="d-flex flex-column gap-3 align-items-center">
                                             <div class="upload-file">
                                                 <input type="file" class="upload-file__input" name="image"
                                                        data-max-size="2"
                                                     accept="{{getFileUploadFormats(skip: '.svg,.webp,.gif')}}" >
                                                 <div class="upload-file__img">
                                                     <div class="temp-img-box">
                                                         <div class="d-flex align-items-center flex-column gap-2">
                                                             <i class="bi bi-upload fs-30"></i>
                                                             <div class="fs-12 text-muted text-capitalize">
                                                                 {{ translate('upload_file') }}
                                                             </div>
                                                         </div>
                                                     </div>
                                                     <img src="#" class="dark-support img-fit-contain border"
                                                         alt="" hidden>
                                                 </div>
                                             </div>

                                             <div class="d-flex flex-column gap-1 upload-img-content text-center">
                                                 <h6 class="text-uppercase mb-1">
                                                     {{ translate('vendor_image') }}
                                                     <span class="text-muted fs-12">({{ translate('optional') }})</span>
                                                 </h6>
                                                 <div class="text-muted text-capitalize">
                                                     {{ translate('image_ratio') . ' ' . '1:1' }}
                                                 </div>
                                             </div>
                                         </div>
                                     </div>
                                 </div>
                             </div>
                         </div>

                         <div class="border p-3 p-xl-4 rounded mt-4">
                             <h4 class="mb-3 text-capitalize">{{ translate('shop_information') }}</h4>
                             <div class="form-group mb-4">
                                 <label class="mb-2 text-capitalize" for="shop_name">
                                     {{ translate('Shop_Name') }}
                                     <span class="text-muted fs-12">({{ translate('optional') }})</span>
                                 </label>
                                 <input class="form-control" type="text" name="shop_name" id="shop_name" maxlength="255"
                                     placeholder="{{ translate('ex') . ': XYZ Shop' }}">
                             </div>
                             <div class="form-group mb-4">
                                 <label class="mb-2 text-capitalize" for="shop_address">
                                     {{ translate('Shop_Address') }}
                                     <span class="text-muted fs-12">({{ translate('optional') }})</span>
                                 </label>
                                 <textarea class="form-control" name="shop_address" id="shop_address" rows="4" maxlength="1000" placeholder="{{ translate('Shop_Address') }}"></textarea>
                             </div>
                         </div>
                         <div class="d-flex justify-content-end mt-4 mb-2 gap-2">
                             <button type="button" class="btn btn-secondary back-to-main-page">
                                 {{ translate('back') }}
                             </button>
                             <button type="submit" class="btn btn-primary" id="vendor-apply-submit">
                                 {{ translate('submit') }}
                             </button>
                         </div>
                     </div>
                 </div>
             </div>
         </div>
     </div>
 </div>
