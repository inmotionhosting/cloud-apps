import { AppModel } from '../models';

export class AppService {
	public createApp( fields ) {
		return AppModel.create( fields );
	}

	public getApp( appId ) {
		return AppModel.findById( appId );
	}

	public getApps() {
		return AppModel.find();
	}
}