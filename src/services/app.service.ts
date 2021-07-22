import { AppModel } from '../models';

export class AppService {
	public createApp() {
		return AppModel.create( { name: 'test' } );
	}
}